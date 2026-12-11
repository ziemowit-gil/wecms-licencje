<?php

namespace App\Http\Controllers;

use App\Hub\Invoicing;
use App\Hub\Ksef\Ksef;
use App\Hub\OrderService;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use App\Models\Site;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');

        return view('orders.index', [
            'status' => $status,
            'orders' => Order::with('customer', 'site', 'service')
                ->when(array_key_exists((string) $status, Order::STATUSES), fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function create(Request $request)
    {
        $site = $request->filled('service')
            ? Service::with('subscriptions.product')->findOrFail($request->integer('service'))
            : Site::with('subscriptions.product')->findOrFail($request->integer('site'));

        return view('orders.form', [
            'site' => $site,
            'renewable' => $site->subscriptions->whereNull('cancelled_at')->filter(fn ($s) => $s->product->isRecurring()),
            'products' => Product::where('active', true)->orderBy('sort')->get(),
        ]);
    }

    public function store(Request $request, OrderService $orders)
    {
        $data = $request->validate([
            'site_id' => ['required_without:service_id', 'nullable', 'exists:sites,id'],
            'service_id' => ['nullable', 'exists:services,id'],
            'subscriptions' => ['array'],
            'subscriptions.*' => ['integer'],
            'products' => ['array'],
            'products.*' => ['integer', Rule::exists('products', 'id')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $site = ! empty($data['site_id']) ? Site::findOrFail($data['site_id']) : Service::findOrFail($data['service_id']);
        $lines = [
            ...$site->subscriptions()->with('product')->whereIn('id', $data['subscriptions'] ?? [])->get()->all(),
            ...Product::whereIn('id', $data['products'] ?? [])->get()->all(),
        ];

        try {
            $order = $orders->create($site, $lines, 'panel', $data['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage() === 'Zamówienie bez pozycji.' ? 'Zaznacz co najmniej jedną pozycję.' : $e->getMessage());
        }

        return redirect()->route('orders.show', $order)->with('status', 'Zamówienie utworzone. Link do płatności możesz wysłać klientowi.');
    }

    public function show(Order $order)
    {
        return view('orders.show', ['order' => $order->load('items.subscription', 'customer', 'site', 'service')]);
    }

    public function pay(Request $request, Order $order, OrderService $orders)
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(array_keys(Order::METHODS))],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'invoice_number' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $orders->markPaid($order, $data['payment_method'], $data['invoice_number'] ?? null, Carbon::parse($data['paid_on'])->setTimeFrom(now()));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('orders.show', $order)->with('status', 'Zamówienie opłacone, usługi przedłużone.');
    }

    public function invoice(Request $request, Order $order)
    {
        $order->forceFill($request->validate(['invoice_number' => ['nullable', 'string', 'max:50']]))->save();

        return back()->with('status', 'Zapisano numer faktury.');
    }

    public function issueInvoice(Order $order)
    {
        try {
            Invoicing::issue($order);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Wystawiono fakturę '.$order->invoice_number.'.');
    }

    public function sendToKsef(Order $order)
    {
        abort_unless(Invoicing::hasInvoice($order) && ! $order->invoice_external_id, 404);
        try {
            $order->ksef_status === 'sent' ? Ksef::refresh($order) : Ksef::send($order->forceFill(['ksef_status' => null]));
        } catch (\RuntimeException $e) {
            return back()->with('error', 'KSeF: '.$e->getMessage());
        }

        return back()->with('status', 'KSeF: '.(Ksef::STATUSES[$order->ksef_status] ?? $order->ksef_status)
            .($order->ksef_number ? ', numer '.$order->ksef_number : '').'.');
    }

    public function cancel(Order $order, OrderService $orders)
    {
        try {
            $orders->cancel($order);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('orders.show', $order)->with('status', 'Zamówienie anulowane.');
    }
}
