<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Services\CustomerStatement;
use App\Services\DiaryRecorder;
use App\Services\OrderBook;
use App\Support\FarmSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:View customer', ['only' => ['index', 'show', 'statement']]);
        $this->middleware('permission:Create customer', ['only' => ['store']]);
        $this->middleware('permission:Update customer', ['only' => ['update']]);
        $this->middleware('permission:Delete customer', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->query('q'));

        $customers = Customer::query()
            ->withCount('sales')
            ->withSum('sales', 'total')
            ->when($request->filled('kind'), fn ($q) => $q->where('kind', $request->input('kind')))
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%$search%")->orWhere('phone', 'like', "%$search%");
            }))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        // What each listed customer still owes.
        $paid = \App\Models\SalePayment::query()
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->whereIn('sales.customer_id', $customers->pluck('id'))
            ->groupBy('sales.customer_id')
            ->selectRaw('sales.customer_id, SUM(sale_payments.amount) as paid')
            ->pluck('paid', 'customer_id');

        return view('customers.index', [
            'pagetitle' => 'Customers',
            'customers' => $customers,
            'paid' => $paid,
            'search' => $search,
            'kinds' => Customer::KINDS,
        ]);
    }

    /** The customer's account: details, credit, open orders, standing orders and the statement. */
    public function show(Request $request, Customer $customer, OrderBook $book, CustomerStatement $statement)
    {
        [$from, $to] = $this->period($request);

        return view('customers.show', [
            'pagetitle' => $customer->name,
            'customer' => $customer->load(['standingOrders']),
            'credit' => $book->credit($customer),
            'statement' => $statement->build($customer, $from, $to),
            'from' => $from, 'to' => $to,
            'orders' => $customer->orders()->with('lines.product')->withSum('payments', 'amount')->latest('ordered_on')->latest('id')->limit(15)->get(),
            'kinds' => Customer::KINDS,
        ]);
    }

    public function statement(Request $request, Customer $customer, CustomerStatement $statement)
    {
        [$from, $to] = $this->period($request);

        return Pdf::loadView('pdf.statement', ['customer' => $customer, 'from' => $from, 'to' => $to, 'statement' => $statement->build($customer, $from, $to),
            'business' => ['name' => FarmSettings::text('farm_name'), 'address' => FarmSettings::text('farm_address'), 'phone' => FarmSettings::text('farm_phone'), 'footer' => FarmSettings::text('invoice_footer')]])
            ->setPaper('a4')->stream('Statement-' . \Illuminate\Support\Str::slug($customer->name) . '-' . $to . '.pdf');
    }

    private function period(Request $request): array
    {
        $to = $request->input('to', DiaryRecorder::today());
        $from = $request->input('from', \Carbon\Carbon::parse($to)->subDays(89)->toDateString());
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);

        return [$from, $to];
    }

    public function store(Request $request)
    {
        Customer::create($this->validated($request));

        return back()->with('success', 'Customer added.');
    }

    public function update(Request $request, Customer $customer)
    {
        $customer->update($this->validated($request));

        return back()->with('success', 'Customer updated.');
    }

    public function destroy(Customer $customer)
    {
        // Invoices keep their history, so a customer with invoices cannot be removed.
        if ($customer->sales()->exists() || $customer->orders()->exists()) {
            return back()->withErrors(['customer' => 'This customer has invoices or orders and cannot be deleted. Mark them inactive instead.']);
        }

        $customer->delete();

        return back()->with('success', 'Customer deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'kind' => ['nullable', Rule::in(array_keys(Customer::KINDS))],
            'contact_person' => 'nullable|string|max:255',
            'credit_limit' => 'nullable|numeric|min:0',
            'payment_terms_days' => 'nullable|integer|min:0|max:365',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:255',
        ]);
        $data['kind'] = $data['kind'] ?? 'retailer';
        $data['payment_terms_days'] = (int) ($data['payment_terms_days'] ?? 0);
        $data['credit_limit'] = isset($data['credit_limit']) && $data['credit_limit'] !== '' ? $data['credit_limit'] : null;
        if ($request->has('active')) {
            $data['active'] = $request->boolean('active');
        }

        return $data;
    }
}
