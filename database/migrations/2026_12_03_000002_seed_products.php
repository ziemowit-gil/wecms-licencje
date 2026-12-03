<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Startowy cennik. Ceny puste („do ustalenia”) — uzupełnia się je w panelu (Cennik). */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $rows = [
            ['wecms-pro', 'weCMS — wersja płatna (licencja roczna)', 'edition', 'standard', null, 'Wszystkie funkcje płatne weCMS: BIP, newsletter, formularze, ankiety, szablony premium, sieć witryn. Klucz licencji trafia do CMS automatycznie.', 'year', true, 10],
            ['donations-basic', 'Darowizny i zbiórki — plan basic', 'module', 'donations', 'basic', 'Duży moduł z osobną licencją: zbiórki online, jedna bramka płatności.', 'year', true, 20],
            ['donations-pro', 'Darowizny i zbiórki — plan pro', 'module', 'donations', 'pro', 'Plan pro: kreator układów stron, wiele bramek, wpłaty cykliczne, role w module.', 'year', true, 21],
            ['donations-setup', 'Wdrożenie modułu Darowizny i zbiórki', 'service', 'donations', null, 'Jednorazowa opłata wdrożeniowa: pierwszą konfigurację modułu robi producent.', 'once', true, 22],
            ['template-premium', 'Szablon witryny premium', 'template', null, null, 'Licencja na szablon płatny (np. kreatywni, pietrus) z dopasowaniem do organizacji.', 'once', true, 30],
            ['hosting-s89', 'Hosting weCMS na serwerze FEER (s89)', 'hosting', null, null, 'Utrzymanie instalacji na naszym serwerze: PHP 8.4, HTTPS, kopie zapasowe, aktualizacje.', 'year', true, 40],
            ['support', 'Opieka techniczna weCMS', 'service', null, null, 'Pomoc techniczna i drobne zmiany w ramach abonamentu.', 'month', true, 50],
        ];
        foreach ($rows as [$code, $name, $type, $feature, $plan, $desc, $period, $orderable, $sort]) {
            DB::table('products')->insert([
                'code' => $code, 'name' => $name, 'type' => $type, 'feature' => $feature, 'plan' => $plan,
                'description' => $desc, 'price_net' => null, 'vat_rate' => 23, 'period' => $period,
                'orderable' => $orderable, 'active' => true, 'sort' => $sort, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('products')->whereIn('code', ['wecms-pro', 'donations-basic', 'donations-pro', 'donations-setup', 'template-premium', 'hosting-s89', 'support'])->delete();
    }
};
