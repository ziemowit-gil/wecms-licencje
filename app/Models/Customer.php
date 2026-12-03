<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['name', 'email', 'contact_person', 'nip', 'notes'];

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class)->latest('issued_on')->latest('id');
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class)->orderBy('name');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest('id');
    }
}
