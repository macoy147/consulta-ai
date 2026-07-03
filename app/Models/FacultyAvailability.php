<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class FacultyAvailability extends Model
{
    protected $table = 'availability_slots';
    protected $guarded = [];
    protected function casts(): array { return ['available_date'=>'date','effective_from'=>'date','effective_until'=>'date','is_active'=>'boolean']; }
    public function staff() { return $this->belongsTo(User::class, 'staff_user_id'); }
}
