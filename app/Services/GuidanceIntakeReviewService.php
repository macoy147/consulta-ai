<?php

namespace App\Services;

use App\Models\User;

class GuidanceIntakeReviewService extends OfficeIntakeReviewService
{
    protected const ROLE = User::ROLE_GUIDANCE_SAO;
    protected const REQUEST_TYPE = 'welfare';
    protected const CATEGORY_CODE = 'student_welfare';
    protected const ACCEPT_REASON = 'Guidance accepted the welfare category and suggested priority.';

}
