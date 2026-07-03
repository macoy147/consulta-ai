<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class RoutingDecision extends Model { protected $guarded=[]; protected function casts(): array{return ['is_final'=>'boolean','validated_at'=>'datetime'];} public function target(){return $this->belongsTo(User::class,'target_user_id');} }
