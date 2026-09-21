<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClassOfferingMeeting extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['position' => 'integer']; }

    public function classOffering() { return $this->belongsTo(ClassOffering::class); }
}
