<?php

namespace App\Services;

use App\Models\User;

class DeanIntakeReviewService extends OfficeIntakeReviewService
{
    protected const ROLE = User::ROLE_DEAN;
    protected const REQUEST_TYPE = 'policy';
    protected const CATEGORY_CODE = 'policy_exception';
    protected const ACCEPT_REASON = 'Dean accepted the policy category and suggested priority.';

}
