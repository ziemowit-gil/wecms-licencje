<?php

namespace App\Hub\Ksef;

use App\Hub\Invoicing;
use App\Models\Order;
use Carbon\CarbonInterface;
use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * Faktura VAT w strukturze FA(3) (schemat 1-0E) do wysyłki do KSeF.
 * Stawka 0 w pozycjach = zwolnienie z VAT („zw”, podstawa z HUB_SELLER_VAT_NOTE).
 */
final class InvoiceXml
{
    public const NS = 'http://crd.gov.pl/wzor/2025/06/25/13775/';

    /** Pola P_13_x / P_14_x dla stawek procentowych. */
    private const RATE_FIELDS = [23 => '1', 22 => '1', 8 => '2', 7 => '2', 5 => '3'];

    private DOMDocument $doc;

    public static function build(Order $order, CarbonInterface $createdAt): string
    {
        return (new self)->make($order, $createdAt);
    }

    private function make(Order $order, CarbonInterface $createdAt): string
    {
        $order->loadMissing('items', 'customer', 'site');
        $seller = config('hub.seller');
        $sellerNip = Ksef::digits((string) $seller['nip']);
        if (strlen($sellerNip) !== 10) {
            throw new RuntimeException('Do KSeF potrzebny jest 10-cyfrowy NIP sprzedawcy (HUB_SELLER_NIP).');
        }
        if (! $order->invoice_number || ! $order->invoice_issued_on) {
            throw new RuntimeException('Zamówienie nie ma jeszcze numeru faktury.');
        }

        $this->doc = new DOMDocument('1.0', 'UTF-8');
        $this->doc->formatOutput = true;
        $root = $this->doc->createElementNS(self::NS, 'Faktura');
        $this->doc->appendChild($root);

        $head = $this->add($root, 'Naglowek');
        $code = $this->add($head, 'KodFormularza', 'FA');
        $code->setAttribute('kodSystemowy', 'FA (3)');
        $code->setAttribute('wersjaSchemy', '1-0E');
        $this->add($head, 'WariantFormularza', '3');
        $this->add($head, 'DataWytworzeniaFa', $createdAt->copy()->utc()->format('Y-m-d\TH:i:s\Z'));
        $this->add($head, 'SystemInfo', 'SektorCMS: licencje i płatności');

        // Sprzedawca
        $p1 = $this->add($root, 'Podmiot1');
        $id = $this->add($p1, 'DaneIdentyfikacyjne');
        $this->add($id, 'NIP', $sellerNip);
        $this->add($id, 'Nazwa', $seller['name']);
        $this->address($p1, (string) $seller['address'], true);
        if (config('hub.contact_email')) {
            $this->add($this->add($p1, 'DaneKontaktowe'), 'Email', config('hub.contact_email'));
        }

        // Nabywca
        $customer = $order->customer;
        $p2 = $this->add($root, 'Podmiot2');
        $id = $this->add($p2, 'DaneIdentyfikacyjne');
        $buyerNip = Ksef::digits((string) $customer->nip);
        strlen($buyerNip) === 10 ? $this->add($id, 'NIP', $buyerNip) : $this->add($id, 'BrakID', '1');
        $this->add($id, 'Nazwa', $customer->name);
        if (trim((string) $customer->address) !== '') {
            $this->address($p2, (string) $customer->address, false);
        }
        if ($customer->email) {
            $this->add($this->add($p2, 'DaneKontaktowe'), 'Email', $customer->email);
        }
        $this->add($p2, 'JST', '2');
        $this->add($p2, 'GV', '2');

        // Faktura
        $fa = $this->add($root, 'Fa');
        $this->add($fa, 'KodWaluty', 'PLN');
        $this->add($fa, 'P_1', $order->invoice_issued_on->toDateString());
        if (trim((string) $seller['place']) !== '') {
            $this->add($fa, 'P_1M', $seller['place']);
        }
        $this->add($fa, 'P_2', $order->invoice_number);
        $this->add($fa, 'P_6', ($order->paid_at ?? $order->invoice_issued_on)->toDateString());

        $sums = [];
        $exempt = 0;
        foreach (Invoicing::vatSummary($order) as $rate => [$net, $vat]) {
            if ($rate === 0) {
                $exempt += $net;

                continue;
            }
            $field = self::RATE_FIELDS[$rate] ?? throw new RuntimeException("Stawka VAT {$rate}% nie jest obsługiwana w KSeF.");
            $sums[$field] ??= [0, 0];
            $sums[$field][0] += $net;
            $sums[$field][1] += $vat;
        }
        ksort($sums);
        foreach ($sums as $field => [$net, $vat]) {
            $this->add($fa, "P_13_{$field}", self::amount($net));
            $this->add($fa, "P_14_{$field}", self::amount($vat));
        }
        if ($exempt > 0) {
            $this->add($fa, 'P_13_7', self::amount($exempt));
        }
        $this->add($fa, 'P_15', self::amount($order->total_gross));

        $notes = $this->add($fa, 'Adnotacje');
        foreach (['P_16', 'P_17', 'P_18', 'P_18A'] as $flag) {
            $this->add($notes, $flag, '2');
        }
        $zw = $this->add($notes, 'Zwolnienie');
        if ($exempt > 0) {
            $this->add($zw, 'P_19', '1');
            $this->add($zw, 'P_19A', trim((string) $seller['vat_note']) ?: 'art. 113 ust. 1 ustawy o VAT');
        } else {
            $this->add($zw, 'P_19N', '1');
        }
        $this->add($this->add($notes, 'NoweSrodkiTransportu'), 'P_22N', '1');
        $this->add($notes, 'P_23', '2');
        $this->add($this->add($notes, 'PMarzy'), 'P_PMarzyN', '1');
        $this->add($fa, 'RodzajFaktury', 'VAT');

        foreach ($order->items as $i => $item) {
            $row = $this->add($fa, 'FaWiersz');
            $this->add($row, 'NrWierszaFa', (string) ($i + 1));
            $this->add($row, 'P_7', $item->description);
            $this->add($row, 'P_8A', 'szt.');
            $this->add($row, 'P_8B', (string) $item->quantity);
            $this->add($row, 'P_9A', self::amount($item->unit_net));
            $this->add($row, 'P_11', self::amount($item->netTotal()));
            $this->add($row, 'P_12', $item->vat_rate === 0 ? 'zw' : (string) $item->vat_rate);
        }

        if ($order->status === 'paid') {
            $pay = $this->add($fa, 'Platnosc');
            $this->add($pay, 'Zaplacono', '1');
            $this->add($pay, 'DataZaplaty', ($order->paid_at ?? $order->invoice_issued_on)->toDateString());
            $this->add($pay, 'FormaPlatnosci', '6');
        }

        $footer = 'Zamówienie '.$order->number.($order->site ? ', witryna '.$order->site->domain : ($order->service ? ', usługa '.$order->service->label() : '')).'.';
        $this->add($this->add($this->add($root, 'Stopka'), 'Informacje'), 'StopkaFaktury', $footer);

        return $this->doc->saveXML();
    }

    private function add(DOMElement $parent, string $name, ?string $value = null): DOMElement
    {
        $el = $this->doc->createElementNS(self::NS, $name);
        if ($value !== null) {
            $el->appendChild($this->doc->createTextNode($value));
        }
        $parent->appendChild($el);

        return $el;
    }

    /** Adres w dwóch liniach: ulica / kod i miasto. */
    private function address(DOMElement $parent, string $address, bool $required): void
    {
        [$street, $postCode, $city] = Invoicing::splitAddress($address);
        $line2 = trim(($postCode ?? '').' '.($city ?? ''));
        $line1 = $street ?: $line2;
        if ($line1 === '' && ! $required) {
            return;
        }
        $adr = $this->add($parent, 'Adres');
        $this->add($adr, 'KodKraju', 'PL');
        $this->add($adr, 'AdresL1', $line1 !== '' ? $line1 : '—');
        if ($street && $line2 !== '') {
            $this->add($adr, 'AdresL2', $line2);
        }
    }

    public static function amount(int $grosze): string
    {
        return number_format($grosze / 100, 2, '.', '');
    }
}
