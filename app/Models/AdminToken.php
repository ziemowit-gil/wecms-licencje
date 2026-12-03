<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AdminToken extends Model
{
    protected $fillable = ['name'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return array{0: self, 1: string} */
    public static function issue(string $name): array
    {
        $plain = 'wca_'.Str::random(48);
        $token = new self(['name' => $name]);
        $token->forceFill(['token_hash' => hash('sha256', $plain), 'hint' => substr($plain, -4)])->save();

        return [$token, $plain];
    }

    public static function findActive(?string $plain): ?self
    {
        if (! $plain || ! str_starts_with($plain, 'wca_')) {
            return null;
        }

        return self::where('token_hash', hash('sha256', $plain))->whereNull('revoked_at')->first();
    }
}
