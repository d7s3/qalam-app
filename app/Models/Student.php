<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRole;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends User
{
    use BelongsToRole;

    public const ROLE = 'student';

    /**
     * Mirsad matches a student by his national id, so staff add or approve none
     * without one. Self-registration is left free: staff fill it in before approving.
     */
    public const NATIONAL_ID_RULE = 'required|digits:10';

    public const NATIONAL_ID_MISSING = 'سجّل رقم هوية الطالب (عشرة أرقام) في بياناته قبل الموافقة عليه.';

    public function commitmentAlerts(): HasMany
    {
        return $this->hasMany(CommitmentAlert::class, 'student_id');
    }
}
