<?php

namespace App\Console\Commands;

use App\Models\AdminToken;
use Illuminate\Console\Command;

class AdminTokenCommand extends Command
{
    protected $signature = 'hub:admin-token {name? : Nazwa tokenu, np. „Mac Ziemowita”}
        {--list : Pokaż tokeny} {--revoke= : Unieważnij token o podanym id} {--file= : Zapisz token do pliku (chmod 600) zamiast wypisywać}';

    protected $description = 'Tokeny ukrytego API administracyjnego';

    public function handle(): int
    {
        if ($this->option('list')) {
            $this->table(['id', 'nazwa', 'końcówka', 'ostatnio', 'IP', 'unieważniony'], AdminToken::all()->map(fn ($t) => [
                $t->id, $t->name, '…'.$t->hint, $t->last_used_at?->format('Y-m-d H:i') ?? '—', $t->last_ip ?? '—', $t->revoked_at?->format('Y-m-d H:i') ?? '',
            ]));

            return self::SUCCESS;
        }

        if ($id = $this->option('revoke')) {
            $token = AdminToken::findOrFail($id);
            $token->forceFill(['revoked_at' => now()])->save();
            $this->info("Unieważniono token #{$token->id} ({$token->name}).");

            return self::SUCCESS;
        }

        [$token, $plain] = AdminToken::issue((string) ($this->argument('name') ?: 'token API'));

        if ($file = $this->option('file')) {
            file_put_contents($file, $plain."\n");
            chmod($file, 0600);
            $this->info("Token #{$token->id} zapisany w {$file}.");
        } else {
            $this->info("Token #{$token->id} (pokazywany tylko raz):");
            $this->line($plain);
        }

        return self::SUCCESS;
    }
}
