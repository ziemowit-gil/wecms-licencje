<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Szablon maila do klienta. Pola {…} uzupełnia App\Hub\MailTemplates danymi witryny. */
class MailTemplate extends Model
{
    protected $fillable = ['code', 'name', 'subject', 'body', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }
}
