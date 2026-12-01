<?php

namespace App\Http\Controllers;

use App\Models\AppString;
use App\Models\DiaryVoiceNote;
use App\Models\Flock;
use App\Models\SmsMessage;
use App\Services\SmsEntry;
use App\Support\AppStrings;
use Illuminate\Http\Request;

/** Mobile app support pages: app wording (English / Yoruba / Pidgin), SMS entry codes and log, voice-note transcript checks. */
class MobileAdminController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:Update settings', ['only' => ['strings', 'saveStrings', 'sms', 'saveCodes', 'testSms']]);
        $this->middleware('permission:Approve diary', ['only' => ['checkVoice']]);
    }

    public function strings()
    {
        $rows = AppString::all()->keyBy('key');

        return view('mobile.strings', ['pagetitle' => 'App wording', 'rows' => collect(AppStrings::DEFAULTS)->map(fn ($d, $k) => [
            'key' => $k, 'en' => $rows[$k]?->en ?: $d['en'], 'yo' => $rows[$k]?->yo ?: $d['yo'], 'pcm' => $rows[$k]?->pcm ?: $d['pcm'],
        ]), 'checked' => ['yo' => AppString::whereNotNull('yo_checked_by')->value('yo_checked_by'), 'pcm' => AppString::whereNotNull('pcm_checked_by')->value('pcm_checked_by')]]);
    }

    public function saveStrings(Request $request)
    {
        $d = $request->validate(['s' => 'required|array', 's.*.en' => 'required|string|max:300', 's.*.yo' => 'nullable|string|max:300', 's.*.pcm' => 'nullable|string|max:300',
            'yo_checked_by' => 'nullable|string|max:120', 'pcm_checked_by' => 'nullable|string|max:120']);
        foreach ($d['s'] as $key => $v) {
            if (! array_key_exists($key, AppStrings::DEFAULTS)) {
                continue;
            }
            AppString::updateOrCreate(['key' => $key], ['en' => $v['en'], 'yo' => $v['yo'] ?? null, 'pcm' => $v['pcm'] ?? null,
                'yo_checked_by' => $d['yo_checked_by'] ?? null, 'pcm_checked_by' => $d['pcm_checked_by'] ?? null]);
        }

        return back()->with('success', 'App wording saved. Phones pick it up the next time they open.');
    }

    public function sms()
    {
        return view('mobile.sms', ['pagetitle' => 'SMS entry', 'flocks' => Flock::where('status', 'active')->orderBy('name')->get(),
            'messages' => SmsMessage::with('user')->latest()->limit(60)->get(), 'provider' => config('services.sms.provider'), 'hasToken' => filled(config('services.sms.webhook_token'))]);
    }

    public function saveCodes(Request $request)
    {
        $d = $request->validate(['codes' => 'array', 'codes.*' => 'nullable|alpha_num|max:10']);
        $codes = array_filter(array_map(fn ($c) => $c ? strtoupper($c) : null, $d['codes'] ?? []));
        if (count($codes) !== count(array_unique($codes))) {
            return back()->withErrors(['codes' => 'Each flock needs a different code.']);
        }
        foreach ($d['codes'] ?? [] as $id => $code) {
            Flock::whereKey($id)->update(['sms_code' => $code ? strtoupper($code) : null]);
        }

        return back()->with('success', 'Flock codes saved.');
    }

    /** Try a message as if it had been texted from a phone (to check the codes and the reply). */
    public function testSms(Request $request, SmsEntry $sms)
    {
        $d = $request->validate(['phone' => 'required|string|max:30', 'text' => 'required|string|max:300']);

        return back()->with('success', 'Reply: ' . $sms->receive($d['phone'], $d['text'], 'test'));
    }

    public function checkVoice(Request $request, DiaryVoiceNote $note)
    {
        $note->update(['transcript_checked' => true, 'checked_by' => $request->user()->id]);

        return back()->with('success', 'Transcript marked as checked.');
    }
}
