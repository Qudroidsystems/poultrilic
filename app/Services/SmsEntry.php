<?php

namespace App\Services;

use App\Models\DailyEntry;
use App\Models\Flock;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\Worker;
use App\Services\Sms\AfricasTalkingSender;
use App\Services\Sms\LogSender;
use App\Services\Sms\SmsSender;
use App\Services\Sms\TermiiSender;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Daily flock records by SMS from basic phones.
 *   <flock code> D<deaths> F<feed bags> E<eggs> [S<eggs sold>] [B<broken>] [X<bad eggs>] [Y]   (Y = for yesterday)
 *   e.g.  "A D2 F3.5 E1240 B12"
 * "HELP" replies with the format. The sender must be a user (or a staff-list person with a login) whose phone matches
 * and who may create daily records. Every message and reply is kept.
 */
class SmsEntry
{
    public const HELP = 'Send: FLOCKCODE D<deaths> F<feed bags> E<eggs> (optional S<sold> B<broken> X<bad> Y=yesterday). Example: A D2 F3.5 E1240 B12';

    public function sender(): SmsSender
    {
        $c = config('services.sms', []);

        return match ($c['provider'] ?? 'log') {
            'africastalking' => new AfricasTalkingSender($c['username'] ?? '', $c['key'] ?? '', $c['from'] ?? null),
            'termii' => new TermiiSender($c['key'] ?? '', $c['from'] ?? 'Poultrilic'),
            default => new LogSender(),
        };
    }

    public static function normalisePhone(string $p): string
    {
        $d = preg_replace('/\D/', '', $p);
        if (str_starts_with($d, '234')) {
            $d = '0' . substr($d, 3);
        }

        return $d;
    }

    public function userFor(string $phone): ?User
    {
        $n = self::normalisePhone($phone);
        if ($n === '') {
            return null;
        }
        $user = User::whereNotNull('phone_number')->get()->first(fn ($u) => self::normalisePhone($u->phone_number) === $n);

        return $user ?? Worker::whereNotNull('phone')->whereNotNull('user_id')->get()->first(fn ($w) => self::normalisePhone($w->phone) === $n)?->user;
    }

    /** Parse a record message. @return array{code: string, data: array, yesterday: bool} */
    public function parse(string $text): array
    {
        $parts = preg_split('/\s+/', strtoupper(trim($text)));
        $code = array_shift($parts);
        $map = ['D' => 'daily_mortality', 'F' => 'daily_feeds', 'E' => 'eggs_produced', 'S' => 'eggs_sold', 'B' => 'broken_egg', 'X' => 'bad_eggs'];
        $data = [];
        $yesterday = false;
        foreach ($parts as $p) {
            if ($p === 'Y') {
                $yesterday = true;
                continue;
            }
            if (! preg_match('/^([DFESBX])(\d+(?:[.,]\d+)?)$/', $p, $m)) {
                throw ValidationException::withMessages(['sms' => "Did not understand \"{$p}\". " . self::HELP]);
            }
            $v = str_replace(',', '.', $m[2]);
            $data[$map[$m[1]]] = $m[1] === 'F' ? (float) $v : (int) $v;
        }
        if (! isset($data['daily_mortality'], $data['daily_feeds'])) {
            throw ValidationException::withMessages(['sms' => 'Deaths (D) and feed (F) are needed. ' . self::HELP]);
        }

        return ['code' => $code, 'data' => $data, 'yesterday' => $yesterday];
    }

    /** Handle one inbound text; returns the reply sent. */
    public function receive(string $phone, string $text, ?string $providerId = null): string
    {
        $in = SmsMessage::create(['direction' => 'in', 'phone' => $phone, 'body' => mb_substr($text, 0, 1000), 'provider_id' => $providerId]);
        $user = $this->userFor($phone);
        $in->update(['user_id' => $user?->id]);
        try {
            if (strtoupper(trim($text)) === 'HELP') {
                $reply = self::HELP;
                $in->update(['status' => 'done', 'result' => 'help']);
            } elseif (! $user) {
                $reply = 'This phone is not registered on the farm system. Ask the farm manager to add your number.';
                $in->update(['status' => 'rejected', 'result' => 'unknown phone']);
            } elseif (! $user->can('Create daily-entry')) {
                $reply = 'Your account cannot record daily flock figures.';
                $in->update(['status' => 'rejected', 'result' => 'no permission']);
            } else {
                $p = $this->parse($text);
                $flock = Flock::where('status', 'active')->where(fn ($q) => $q->where('sms_code', $p['code'])->orWhere('id', ctype_digit($p['code']) ? (int) $p['code'] : 0))->first();
                if (! $flock) {
                    throw ValidationException::withMessages(['sms' => "No active flock with code {$p['code']}."]);
                }
                $date = Carbon::parse(DiaryRecorder::today())->subDays($p['yesterday'] ? 1 : 0)->toDateString();
                $existing = DailyEntry::forFlock($flock->id)->whereDate('entry_date', $date)->first();
                $data = $p['data'] + ['entry_date' => $date, 'source' => 'sms', 'reported_at' => now(), 'notes' => 'By SMS from ' . $user->name];
                if (($data['eggs_sold'] ?? 0) > 0 && ($w = app(FlockHealth::class)->eggWithdrawal($flock->id, $date))) {
                    throw ValidationException::withMessages(['sms' => 'Eggs from ' . $flock->display_name . ' must not be sold yet (medicine withdrawal). Record without S.']);
                }
                $entry = DB::transaction(fn () => app(DailyEntryRecorder::class)->record($flock, $data, $existing));
                $reply = ($existing ? 'Updated ' : 'Recorded ') . $flock->display_name . ' ' . Carbon::parse($date)->format('j M') . ': deaths ' . $entry->daily_mortality
                    . ', feed ' . rtrim(rtrim(number_format($entry->daily_feeds, 2), '0'), '.') . ' bags, eggs ' . number_format((int) $entry->eggs_produced) . '. Birds now ' . number_format($flock->fresh()->current_bird_count) . '.';
                $in->update(['status' => 'done', 'result' => 'daily entry ' . $entry->id]);
            }
        } catch (ValidationException $e) {
            $reply = collect($e->errors())->flatten()->first();
            $in->update(['status' => 'rejected', 'result' => mb_substr($reply, 0, 250)]);
        }
        $this->send($phone, $reply, $user);

        return $reply;
    }

    public function send(string $phone, string $text, ?User $user = null): SmsMessage
    {
        $out = SmsMessage::create(['direction' => 'out', 'phone' => $phone, 'body' => $text, 'user_id' => $user?->id, 'status' => 'sent']);
        try {
            $id = $this->sender()->send($phone, $text);
            $out->update(['provider_id' => $id, 'status' => $this->sender()->name() === 'log' ? 'logged' : 'sent']);
        } catch (\Throwable $e) {
            report($e);
            $out->update(['status' => 'failed', 'result' => mb_substr($e->getMessage(), 0, 250)]);
        }

        return $out;
    }
}
