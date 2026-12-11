<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** weCMS nazywa się teraz SektorCMS: nazwy produktów z cennika (tylko te, które nie były zmieniane ręcznie). */
return new class extends Migration
{
    private const NAMES = [
        'weCMS — wersja płatna (licencja roczna)' => 'SektorCMS — wersja płatna (licencja roczna)',
        'Hosting weCMS na serwerze FEER (s89)' => 'Hosting SektorCMS na serwerze FEER (s89)',
        'Opieka techniczna weCMS' => 'Opieka techniczna SektorCMS',
    ];

    public function up(): void
    {
        foreach (self::NAMES as $old => $new) {
            DB::table('products')->where('name', $old)->update(['name' => $new]);
        }
    }

    public function down(): void
    {
        foreach (self::NAMES as $old => $new) {
            DB::table('products')->where('name', $new)->update(['name' => $old]);
        }
    }
};
