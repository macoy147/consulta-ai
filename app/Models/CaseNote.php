<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CaseNote extends Model { protected $guarded=[]; public function author(){return $this->belongsTo(User::class,'author_user_id');} }
