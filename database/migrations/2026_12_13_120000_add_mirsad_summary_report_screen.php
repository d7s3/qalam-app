<?php

use App\Models\Role;
use App\Models\Screen;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The file Mirsad imports carries national ids, so it starts with the two
     * offices that hand it over. A screen is still made for the teacher and the
     * guardian, unchecked: a report with no screen of its own would be open to
     * every role that reads reports.
     */
    public function up(): void
    {
        foreach (['manager', 'supervisor', 'teacher', 'guardian'] as $key) {
            $role = Role::where('key', $key)->first();

            if (! $role) {
                continue;
            }

            $screen = Screen::firstOrCreate(
                ['route_name' => "{$key}.reports.mirsad-summary"],
                [
                    'owner_role_id' => $role->id,
                    'group_label' => 'التقارير',
                    'label' => 'ملخص الفترة لمِرصَد',
                    'sort_order' => Screen::where('owner_role_id', $role->id)->max('sort_order') + 1,
                    'is_protected' => false,
                ],
            );

            if (in_array($key, ['manager', 'supervisor'], true)) {
                $screen->permissions()->firstOrCreate(['role_id' => $role->id]);
            }
        }
    }

    public function down(): void
    {
        Screen::where('route_name', 'like', '%.reports.mirsad-summary')->delete();
    }
};
