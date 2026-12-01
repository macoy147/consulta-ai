<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class HitlRecord extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $hidden = ['payload'];
    protected function casts(): array { return ['payload' => 'encrypted:array', 'created_at' => 'immutable_datetime']; }
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('HITL history cannot be changed.'));
        static::deleting(fn () => throw new LogicException('HITL history cannot be deleted.'));
    }
}
