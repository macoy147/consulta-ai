<?php

namespace App\Models;

use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @method static \Illuminate\Database\Eloquent\Builder<static> currentVerified()
 *
 * @mixin Builder<static>
 */
class StudyLoad extends Model
{
    protected $guarded = [];

    protected $hidden = ['verification_submission'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'enrollment_revision' => 'integer', 'verification_submission' => 'encrypted:array'];
    }

    public function term()
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_user_id');
    }

    public function items()
    {
        return $this->hasMany(StudyLoadItem::class);
    }

    public static function currentVerifiedForStudent(User $student): ?self
    {
        if (! $student->isStudent()) {
            return null;
        }
        $today = SchoolTime::today()->toDateString();
        $terms = AcademicTerm::where('is_active', true)
            ->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)
            ->limit(2)->pluck('id');
        if ($terms->count() !== 1) {
            return null;
        }

        return static::where('student_user_id', $student->id)->where('academic_term_id', $terms->first())
            ->currentVerified()->with('term')->first();
    }

    public function scopeCurrentVerified($query)
    {
        return $query->where('enrollment_status', 'officially_enrolled')->whereNotNull('verified_at')
            ->whereHas('term', fn ($term) => $term->where('is_active', true)
                ->whereDate('start_date', '<=', SchoolTime::today()->toDateString())->whereDate('end_date', '>=', SchoolTime::today()->toDateString()));
    }
}
