<?php

use App\Livewire\Manager\Students as ManagerStudents;
use App\Livewire\Supervisor\FormResponses;
use App\Models\Attendance;
use App\Models\Ayah;
use App\Models\Circle;
use App\Models\ExamLevel;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\Manager;
use App\Models\Stage;
use App\Models\Student;
use App\Models\StudentExam;
use App\Models\StudentPlan;
use App\Models\StudentPlanDay;
use App\Models\Supervisor;
use App\Models\Surah;
use App\Models\Teacher;
use App\Services\Reports\ReportCatalogue;
use App\Support\Scope;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * The period's summary Mirsad imports (عقد ملف الملخص, 13 Dec 2026): headings
 * word for word on the first line under a byte-order mark, one row per
 * student, and an empty cell where there was nothing to measure.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-11-20 08:00:00');

    $this->stage = Stage::factory()->create(['name' => 'تأهيل']);
    $this->circle = Circle::factory()->create(['stage_id' => $this->stage->id]);
    $this->teacher = Teacher::factory()->create();
    $this->teacher->circles()->attach($this->circle->id);
    $this->manager = Manager::factory()->create();

    // 1–5 Nov 2026 is Sunday to Thursday: five working days on the default week.
    $this->ahmad = Student::factory()->create([
        'name' => 'أحمد سالم', 'national_id' => '١٠٢٣٤٥٦٧٨٩', 'circle_id' => $this->circle->id, 'status' => 'active',
    ]);
    $this->badr = Student::factory()->create([
        'name' => 'بدر', 'national_id' => null, 'circle_id' => $this->circle->id, 'status' => 'left',
    ]);

    foreach (['2026-11-01' => 'present', '2026-11-02' => 'present', '2026-11-03' => 'present', '2026-11-04' => 'late', '2026-11-05' => 'absent'] as $date => $status) {
        Attendance::create([
            'student_id' => $this->ahmad->id, 'circle_id' => $this->circle->id,
            'teacher_id' => $this->teacher->id, 'date' => $date, 'status' => $status,
        ]);
    }

    $level = ExamLevel::create(['name' => 'المستوى الأول']);
    StudentExam::create(['student_id' => $this->ahmad->id, 'exam_level_id' => $level->id,
        'date_time' => '2026-11-02 10:00:00', 'score_percentage' => 90, 'status' => 'completed']);
    StudentExam::create(['student_id' => $this->ahmad->id, 'exam_level_id' => $level->id,
        'date_time' => '2026-11-04 10:00:00', 'score_percentage' => 75, 'status' => 'completed']);

    // Four plan days, each with memorisation and review; three recited: 6 of 8.
    $surah = Surah::create([
        'number' => 1, 'name_arabic' => 'الفاتحة', 'name_simple' => 'Al-Fatihah',
        'revelation_place' => 'makkah', 'revelation_order' => 5, 'verses_count' => 7,
        'start_page' => 1, 'end_page' => 1,
    ]);
    $ayah = Ayah::create([
        'surah_id' => $surah->id, 'verse_number' => 1, 'verse_key' => '1:1',
        'juz_number' => 1, 'hizb_number' => 1, 'rub_number' => 1,
        'page_number' => 1, 'ruku_number' => 1, 'manzil_number' => 1,
        'text_uthmani' => '…',
    ]);
    $plan = StudentPlan::create([
        'student_id' => $this->ahmad->id, 'teacher_id' => $this->teacher->id,
        'start_date' => '2026-11-01', 'days_count' => 4,
        'active_days' => json_encode([0, 1, 2, 3, 4]), 'plan_type' => 'hifz_review',
        'status' => 'active', 'is_approved' => true,
    ]);
    foreach (['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-04'] as $i => $date) {
        StudentPlanDay::create([
            'student_plan_id' => $plan->id, 'date' => $date, 'day_name' => 'يوم',
            'from_ayah_id' => $ayah->id, 'to_ayah_id' => $ayah->id,
            'review_from_ayah_id' => $ayah->id, 'review_to_ayah_id' => $ayah->id,
            'hifz_achievement' => $i < 3 ? 3 : null,
            'review_achievement' => $i < 3 ? 3 : null,
        ]);
    }

    /** The file the manager downloads, as its lines. */
    $this->download = function (array $set = []): string {
        $component = Livewire::actingAs($this->manager, 'manager')
            ->test('shared.report-runner', ['report' => 'mirsad-summary'])
            ->set('from', '2026-11-01')
            ->set('to', '2026-11-05')
            ->set('period', '1448 - الفصل الأول');

        foreach ($set as $property => $value) {
            $component->set($property, $value);
        }

        ob_start();
        $component->instance()->exportCsv()->sendContent();

        return ob_get_clean();
    };
});

function csvLines(string $body): array
{
    return array_map(
        fn (string $line) => str_getcsv($line, ',', '"', ''),
        explode("\n", trim(substr($body, strlen("\u{FEFF}")))),
    );
}

it('writes the headings word for word, first, under a byte-order mark', function () {
    $body = ($this->download)();

    // Bare, not quoted: Mirsad reads the mark and the first heading together.
    expect($body)->toStartWith("\u{FEFF}رقم الهوية,الاسم,")
        ->and(csvLines($body)[0])->toBe([
            'رقم الهوية', 'الاسم', 'البرنامج', 'الفترة', 'تاريخ الملخص', 'المصدر',
            'الحصص المقررة', 'الحصص المحضورة', 'نسبة الإنجاز', 'متوسط الاختبارات', 'الحالة',
        ]);
});

it('fills a student\'s row from his attendance, plan and examinations', function () {
    expect(csvLines(($this->download)())[1])->toBe([
        '1023456789', 'أحمد سالم', 'تأهيل', '1448 - الفصل الأول', '2026-11-05', 'منصة قلم',
        '5', '4', '75', '82.5', 'منتظم',
    ]);
});

it('leaves a cell empty, never a nought, where there is nothing to measure', function () {
    // No id, out of the academy before the period: no days, no plan, no examinations.
    expect(csvLines(($this->download)())[2])->toBe([
        '', 'بدر', 'تأهيل', '1448 - الفصل الأول', '2026-11-05', 'منصة قلم',
        '', '', '', '', 'انسحب',
    ]);
});

it('writes the programme name Mirsad knows when one is given', function () {
    $lines = csvLines(($this->download)(['programme' => 'برنامج التأهيل العلمي']));

    expect(array_column(array_slice($lines, 1), 2))->toBe(['برنامج التأهيل العلمي', 'برنامج التأهيل العلمي']);
});

it('will not hand over a file without its period', function () {
    Livewire::actingAs($this->manager, 'manager')
        ->test('shared.report-runner', ['report' => 'mirsad-summary'])
        ->call('exportCsv')
        ->assertHasErrors(['period' => 'required']);
});

it('opens to the manager and supervisor, not to the teacher or guardian', function () {
    $supervisor = Supervisor::factory()->create();
    $supervisor->stages()->attach($this->stage->id);

    $keys = fn ($user, string $role) => array_map(fn ($r) => $r->key(), ReportCatalogue::for(Scope::for($user, $role)));

    expect($keys($this->manager, 'manager'))->toContain('mirsad-summary')
        ->and($keys($supervisor, 'supervisor'))->toContain('mirsad-summary')
        ->and($keys($this->teacher, 'teacher'))->not->toContain('mirsad-summary');
});

describe('the national id staff must give', function () {
    it('is required, ten digits, when a supervisor makes a student from a form response', function (string $given, string $rule) {
        $supervisor = Supervisor::factory()->create();
        $supervisor->stages()->attach($this->stage->id);
        $form = Form::create([
            'supervisor_id' => $supervisor->id, 'title' => 'استمارة', 'slug' => 'reg', 'color' => '#14b8a6',
            'fields' => [['id' => 'f_name', 'type' => 'text', 'label' => 'الاسم', 'is_student_name' => true]],
        ]);
        $response = FormResponse::create(['form_id' => $form->id, 'answers' => ['f_name' => 'خالد']]);

        Livewire::actingAs($supervisor, 'supervisor')
            ->test(FormResponses::class, ['formId' => $form->id])
            ->call('openCreateModal', $response->id)
            ->set('newStudentNationalId', $given)
            ->call('createStudentAccount')
            ->assertHasErrors(['newStudentNationalId' => $rule]);

        expect(Student::where('name', 'خالد')->exists())->toBeFalse();
    })->with([
        'missing' => ['', 'required'],
        'too short' => ['12345', 'digits'],
        'not digits' => ['10234a6789', 'digits'],
    ]);

    it('sends a bulk response without one to review, and creates it once given', function () {
        $supervisor = Supervisor::factory()->create();
        $supervisor->stages()->attach($this->stage->id);
        $form = Form::create([
            'supervisor_id' => $supervisor->id, 'title' => 'استمارة', 'slug' => 'bulk', 'color' => '#14b8a6',
            'fields' => [
                ['id' => 'f_name', 'type' => 'text', 'label' => 'الاسم', 'is_student_name' => true],
                ['id' => 'f_id', 'type' => 'text', 'label' => 'رقم الهوية'],
            ],
        ]);
        FormResponse::create(['form_id' => $form->id, 'answers' => ['f_name' => 'جاهز', 'f_id' => '١٠٠٠٠٠٠٠٢٠']]);
        $without = FormResponse::create(['form_id' => $form->id, 'answers' => ['f_name' => 'بلا هوية']]);

        $component = Livewire::actingAs($supervisor, 'supervisor')
            ->test(FormResponses::class, ['formId' => $form->id])
            ->call('openBulkModal')
            ->call('analyzeBulk');

        expect(array_column($component->get('bulkReady'), 'name'))->toBe(['جاهز'])
            ->and(array_column($component->get('bulkNeedsReview'), 'name'))->toBe(['بلا هوية']);

        $component->call('createReadyStudents')
            ->call('createReviewedStudent', $without->id)
            ->assertHasErrors("reviewEdits.{$without->id}.national_id")
            ->set("reviewEdits.{$without->id}.national_id", '1000000021')
            ->call('createReviewedStudent', $without->id);

        expect(Student::where('name', 'جاهز')->value('national_id'))->toBe('1000000020')
            ->and(Student::where('name', 'بلا هوية')->value('national_id'))->toBe('1000000021');
    });

    it('is asked of a teacher who adds a student', function () {
        Livewire::actingAs($this->teacher, 'teacher')
            ->test('teacher.student-manager')
            ->set('name', 'سعد محمد')
            ->call('createStudent')
            ->assertHasErrors(['national_id' => 'required']);

        expect(Student::where('name', 'سعد محمد')->exists())->toBeFalse();
    });

    it('stops a manager approving a student who has none', function () {
        $pending = Student::factory()->create(['national_id' => null, 'is_approved' => false]);

        Livewire::actingAs($this->manager, 'manager')
            ->test(ManagerStudents::class)
            ->call('approve', $pending->id);

        expect($pending->fresh()->is_approved)->toBeFalse();

        $pending->update(['national_id' => '1023456780']);

        Livewire::actingAs($this->manager, 'manager')
            ->test(ManagerStudents::class)
            ->call('approve', $pending->id);

        expect($pending->fresh()->is_approved)->toBeTrue();
    });

    it('stops a supervisor admitting an unapproved student who has none, but not one already approved', function () {
        $supervisor = Supervisor::factory()->create();
        $supervisor->stages()->attach($this->stage->id);
        $unapproved = Student::factory()->create(['national_id' => null, 'is_approved' => false, 'stage_id' => null]);
        $approved = Student::factory()->create(['national_id' => null, 'is_approved' => true, 'stage_id' => null]);

        foreach ([$unapproved, $approved] as $student) {
            Livewire::actingAs($supervisor, 'supervisor')
                ->test('supervisor.placement-requests')
                ->set('admitStage', $this->stage->id)
                ->call('admit', $student->id);
        }

        expect($unapproved->fresh()->stage_id)->toBeNull()
            ->and($approved->fresh()->stage_id)->toBe($this->stage->id);
    });
});
