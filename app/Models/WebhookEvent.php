<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Journal des webhooks reçus : garantit qu'un même événement n'est traité qu'une fois */
class WebhookEvent extends Model
{
    protected $fillable = ['provider', 'event_id', 'name', 'payload', 'processed_at', 'attempts', 'last_error'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
