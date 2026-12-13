<?php

use App\Http\Controllers\HeldScreenController;
use App\Http\Controllers\Manager\BackupController;
use App\Http\Controllers\Student\StudentPlanPrintController;
use App\Http\Controllers\Teacher\TasmeehDataController;
use App\Livewire\Auth\Student\Register;
use App\Livewire\Manager\PendingApprovals;
use App\Livewire\Public\CircleReport as PublicCircleReport;
use App\Livewire\Public\CoinRedemption as PublicCoinRedemption;
use App\Livewire\Public\FormReport;
use App\Livewire\Public\FormSubmit;
use App\Livewire\Public\ResultsDisplay as PublicResultsDisplay;
use App\Models\Form;
use App\Models\FormAssignment;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentPlan;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Services\MessagingService;
use App\Support\LearningSayings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf;

// A fresh saying on every visit, read from code rather than the database so the
// busiest unauthenticated route in the application still runs no query.
Route::get('/', fn () => view('welcome', ['saying' => LearningSayings::random()]))->name('home');

Route::get('/pending-approval', fn () => view('pending-approval'))
    ->middleware('auth:manager,supervisor,teacher,student,guardian,staff')
    ->name('pending-approval');

Route::post('logout', function (Request $request) {
    $guard = request()->route('guard');

    if ($guard) {
        auth()->guard($guard)->logout();
    } else {
        $guards = ['student', 'manager', 'supervisor', 'teacher', 'guardian', 'staff', 'web'];

        foreach ($guards as $guard) {
            if (auth()->guard($guard)->check()) {
                auth()->guard($guard)->logout();
            }
        }
    }

    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('home');
})->name('logout');

// Lets a user who is already authenticated under one guard switch, with one
// click and no password, into another guard for the same account — now that
// all roles live on one `users` row, "switching role" just means logging
// the same row into another guard, after confirming (server-side) that a
// `user_roles` entry for that role actually exists.
Route::post('/switch-role/{guard}', function (string $guard) {
    if (! array_key_exists($guard, MessagingService::MODELS)) {
        abort(404);
    }

    $currentUser = collect(array_keys(MessagingService::MODELS))
        ->map(fn ($g) => auth()->guard($g)->user())
        ->filter()
        ->first();

    if (! $currentUser || ! $currentUser->hasRole($guard)) {
        abort(403);
    }

    if (! auth()->guard($guard)->check() || auth()->guard($guard)->id() !== $currentUser->id) {
        $modelClass = MessagingService::MODELS[$guard];
        $target = $modelClass::findOrFail($currentUser->id);
        auth()->guard($guard)->login($target);
    }

    return redirect()->route("{$guard}.dashboard");
})->middleware('auth:manager,supervisor,teacher,student,guardian,staff')->name('switch-role');

$roles = [
    'manager' => 'مدير',
    'supervisor' => 'مشرف',
    'teacher' => 'معلم',
    'student' => 'طالب',
    'guardian' => 'ولي أمر',
    'staff' => 'موظف',
];

Route::middleware('auth:manager,supervisor,teacher,student,guardian,staff')->group(function () use ($roles) {
    Route::get('dashboard', function () use ($roles) {
        foreach (array_keys($roles) as $roleKey) {
            if (auth()->guard($roleKey)->check()) {
                return redirect()->route("{$roleKey}.dashboard");
            }
        }

        return redirect()->route('home');
    })->name('dashboard');
});

Route::middleware(['auth:manager', 'approved', 'password.changed', 'page.enabled'])->prefix('manager')->name('manager.')->group(function () {
    Route::view('/self-program-weeks', 'shared.self-program-weeks')->name('self-program-weeks');
    Route::view('/student-behavior', 'manager.student-behavior')->name('student-behavior');
    Route::view('/student-notices', 'manager.student-notices')->name('student-notices');
    Route::view('/student-log', 'shared.student-log')->name('student-log');
    Route::view('/motivations', 'shared.motivations')->name('motivations');
    Route::view('/portal', 'shared.portal')->name('portal');
    Route::view('/self-program-tracks', 'shared.self-program-tracks')->name('self-program-tracks');
    Route::view('/period-values', 'shared.period-values')->name('period-values');
    Route::view('/event-visibility', 'shared.event-visibility')->name('event-visibility');
    Route::view('/my-day', 'shared.my-day')->name('my-day');
    Route::view('/task-board', 'shared.task-board')->name('task-board');
    Route::view('/task-automation', 'shared.task-automation')->name('task-automation');
    Route::livewire('/pending-approvals', PendingApprovals::class)->name('pending-approvals');
    Route::view('/stages', 'manager.stages')->name('stages');
    Route::view('/circles', 'manager.circles')->name('circles');
    Route::view('/supervisors', 'manager.supervisors')->name('supervisors');
    Route::view('/teachers', 'manager.teachers')->name('teachers');
    Route::view('/students', 'manager.students')->name('students');
    Route::view('/self-program-progress', 'manager.self-program-progress')->name('self-program-progress');
    Route::view('/commitment', 'shared.commitment', ['role' => 'manager'])->name('commitment');
    Route::view('/self-program-record', 'manager.self-program-record')->name('self-program-record');
    Route::view('/guardians', 'manager.guardians')->name('guardians');
    Route::view('/attendance-reports', 'manager.attendance-reports')->name('attendance-reports');
    Route::view('/yearly-attendance', 'manager.yearly-attendance')->name('yearly-attendance');
    Route::view('/academic-calendar', 'manager.academic-calendar')->name('academic-calendar');
    Route::view('/quranic-achievement', 'manager.quranic-achievement-report')->name('quranic-achievement');
    Route::view('/attendance/{circleId}/{date}', 'manager.student-attendance-list')->name('attendance-list');
    Route::view('/ai-analysis', 'manager.ai-analysis')->name('ai-analysis');
    Route::view('/ai-settings', 'manager.ai-settings')->name('ai-settings');
    Route::view('/quran-editor', 'manager.quran-editor')->name('quran-editor');
    Route::view('/settings', 'manager.settings')->name('settings');
    Route::view('/whatsapp-settings', 'manager.whatsapp-settings')->name('whatsapp-settings');
    Route::view('/exceeded-limits', 'manager.exceeded-limits')->name('exceeded-limits');
    Route::view('/backups/{filename}', 'manager.backup-browser')->name('backup-browser');
    Route::view('/exam-levels', 'manager.exam-levels')->name('exam-levels');
    Route::view('/student-exams', 'manager.student-exams')->name('student-exams');
    Route::view('/tasks', 'manager.tasks')->name('tasks');
    Route::view('/api-docs', 'manager.api-docs')->name('api-docs');
    Route::view('/messages', 'manager.messages')->name('messages');
    Route::view('/role-permissions', 'manager.role-permissions')->name('role-permissions');
    Route::view('/user-access', 'manager.user-access')->name('user-access');
    Route::view('/stage-access', 'manager.stage-access')->name('stage-access');
    Route::view('/reports', 'manager.reports')->name('reports');

    // Screens this office carries from the ones beneath it. The name of
    // the screen is the address, so permission is asked about the screen
    // itself and nothing new is opened by having a second way in.
    Route::get('/held/{screen}', HeldScreenController::class)
        ->where('screen', '[a-z-]+\.[a-z.-]+')
        ->name('held');
    // A named route per report, so each is a link that can be kept and
    // so each has a screen of its own whose permission can be set.
    foreach ([
        'attendance', 'memorization', 'self-program', 'mutun', 'exams',
        'gamification', 'retention', 'family-contact', 'teacher-performance',
        'forms', 'tasks', 'supervision', 'mirsad-summary',
    ] as $report) {
        Route::get('/reports/'.$report, fn () => view('manager.reports', ['report' => $report]))
            ->name('reports.'.$report);
    }
    Route::view('/staff-members', 'manager.staff-members')->name('staff-members');
    Route::view('/managers', 'manager.managers')->name('managers');
    Route::view('/forms', 'manager.forms')->name('forms');
    Route::get('/forms/create', fn () => view('manager.form-create'))->name('forms.create');
    Route::get('/forms/{id}/edit', fn ($id) => view('manager.form-edit', ['formId' => $id]))->name('forms.edit');
    Route::get('/forms/{id}/responses', fn ($id) => view('manager.form-responses', ['formId' => $id]))->name('forms.responses');
    Route::view('/guide', 'shared.guide')->name('guide');
});

// تسجيل حساب جديد: صفحة عامة واحدة، كل التسجيلات الذاتية تُنشأ كطالب بانتظار
// موافقة المشرف، اللي بعدين يقدر يغيّر نوع الحساب من صفحة طلبات التسجيل.
Route::middleware('guest:manager,supervisor,teacher,student,guardian')
    ->get('/register', Register::class)
    ->name('register');

// مسارات لوحة التحكم (Dashboard Routes) لكل دور
Route::middleware(['auth:manager', 'approved', 'password.changed'])->get('/manager/dashboard', fn () => view('manager.dashboard'))->name('manager.dashboard');

// تنزيل النسخ الاحتياطية عبر بثّ HTTP عادي (خارج دورة Livewire) لتفادي تحميل الملف كاملاً في الذاكرة.
Route::middleware(['auth:manager', 'approved', 'password.changed'])->prefix('manager')->name('manager.')->group(function () {
    Route::get('/backup/download', [BackupController::class, 'downloadCurrent'])->name('backup.download');
    Route::get('/backup/download/{filename}', [BackupController::class, 'downloadStored'])->name('backup.download.stored');
});
Route::middleware(['auth:supervisor', 'approved', 'password.changed', 'page.enabled', 'surveys.required'])->prefix('supervisor')->name('supervisor.')->group(function () {
    Route::view('/student-log', 'shared.student-log')->name('student-log');
    Route::view('/motivations', 'shared.motivations')->name('motivations');
    Route::view('/portal', 'shared.portal')->name('portal');
    Route::view('/self-program-tracks', 'shared.self-program-tracks')->name('self-program-tracks');
    Route::view('/period-values', 'shared.period-values')->name('period-values');
    Route::view('/event-visibility', 'shared.event-visibility')->name('event-visibility');
    Route::view('/my-day', 'shared.my-day')->name('my-day');
    Route::view('/task-board', 'shared.task-board')->name('task-board');
    Route::view('/task-automation', 'shared.task-automation')->name('task-automation');
    Route::view('/placement-requests', 'supervisor.placement-requests')->name('placement-requests');
    Route::get('/dashboard', fn () => view('supervisor.dashboard'))->name('dashboard');
    Route::view('/teachers', 'supervisor.teachers')->name('teachers');
    Route::view('/odes', 'supervisor.odes')->name('odes');
    Route::view('/odes/paths', 'supervisor.ode-paths')->name('odes.paths');
    Route::view('/hadiths', 'supervisor.hadiths')->name('hadiths');
    Route::view('/hadiths/paths', 'supervisor.hadith-paths')->name('hadiths.paths');
    Route::view('/hadiths/create-plan', 'supervisor.hadith-plan-creator')->name('hadiths.create-plan');
    Route::view('/odes/plans', 'supervisor.ode-plans')->name('odes.plans');
    Route::view('/odes/create-plan', 'supervisor.ode-plan-creator')->name('odes.create-plan');
    Route::view('/circles', 'supervisor.circles')->name('circles');
    Route::get('/circles/{circle}/report', fn ($circle) => view('supervisor.circle-report', ['circleId' => $circle]))->name('circles.report');
    Route::get('/stages/{stage}/report', fn ($stage) => view('supervisor.stage-report', ['stageId' => $stage]))->name('stages.report');
    Route::view('/teacher-competitions', 'supervisor.teacher-competitions')->name('teacher-competitions');
    Route::get('/teacher-competitions/{competition}', fn ($competition) => view('supervisor.teacher-competition-manage', ['competitionId' => $competition]))->name('teacher-competitions.manage');
    Route::view('/students', 'supervisor.students')->name('students');
    Route::view('/self-program-weeks', 'shared.self-program-weeks')->name('self-program-weeks');
    Route::view('/self-program-progress', 'supervisor.self-program-progress')->name('self-program-progress');
    Route::view('/commitment', 'shared.commitment', ['role' => 'supervisor'])->name('commitment');
    Route::view('/self-program-record', 'supervisor.self-program-record')->name('self-program-record');
    Route::view('/reports', 'supervisor.reports')->name('reports');

    // Screens this office carries from the ones beneath it. The name of
    // the screen is the address, so permission is asked about the screen
    // itself and nothing new is opened by having a second way in.
    Route::get('/held/{screen}', HeldScreenController::class)
        ->where('screen', '[a-z-]+\.[a-z.-]+')
        ->name('held');
    // A named route per report, so each is a link that can be kept and
    // so each has a screen of its own whose permission can be set.
    foreach ([
        'attendance', 'memorization', 'self-program', 'mutun', 'exams',
        'gamification', 'retention', 'family-contact', 'teacher-performance',
        'forms', 'tasks', 'supervision', 'mirsad-summary',
    ] as $report) {
        Route::get('/reports/'.$report, fn () => view('supervisor.reports', ['report' => $report]))
            ->name('reports.'.$report);
    }
    Route::view('/competitions', 'supervisor.competitions')->name('competitions');
    Route::get('/competitions/{competition}/gamification', fn ($competition) => view('supervisor.gamification', ['competitionId' => $competition]))->name('competitions.gamification');
    Route::get('/competitions/{competition}/standings', fn ($competition) => view('supervisor.competition-standings', ['competitionId' => $competition]))->name('competitions.standings');
    Route::view('/exceeded-limits', 'supervisor.exceeded-limits')->name('exceeded-limits');
    Route::view('/academic-calendar', 'supervisor.academic-calendar')->name('academic-calendar');
    Route::view('/yearly-attendance', 'supervisor.yearly-attendance')->name('yearly-attendance');
    Route::view('/tasks', 'supervisor.tasks')->name('tasks');
    Route::view('/whatsapp-settings', 'supervisor.whatsapp-settings')->name('whatsapp-settings');
    Route::view('/messages', 'supervisor.messages')->name('messages');

    // Forms Builder Routes
    Route::view('/forms', 'supervisor.forms')->name('forms');
    Route::get('/forms/create', fn () => view('supervisor.form-create'))->name('forms.create');
    Route::get('/forms/{id}/edit', fn ($id) => view('supervisor.form-edit', ['formId' => $id]))->name('forms.edit');
    Route::get('/forms/{id}/responses', fn ($id) => view('supervisor.form-responses', ['formId' => $id]))->name('forms.responses');

    Route::view('/guide', 'shared.guide')->name('guide');
});
Route::middleware(['auth:teacher', 'approved', 'password.changed', 'page.enabled', 'surveys.required'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::view('/self-program-weeks', 'shared.self-program-weeks')->name('self-program-weeks');
    Route::view('/student-log', 'shared.student-log')->name('student-log');
    Route::view('/motivations', 'shared.motivations')->name('motivations');
    Route::view('/portal', 'shared.portal')->name('portal');
    Route::view('/my-day', 'shared.my-day')->name('my-day');
    Route::view('/task-board', 'shared.task-board')->name('task-board');
    Route::view('/task-automation', 'shared.task-automation')->name('task-automation');
    $appShellRoute = function ($tab) {
        return function () use ($tab) {
            return view('teacher.app-shell', ['initialTab' => $tab]);
        };
    };

    Route::get('/dashboard', fn () => view('teacher.dashboard'))->name('dashboard');

    // SPA Routes (5 Tabs)
    Route::get('/attendance', $appShellRoute('attendance'))->name('attendance');
    Route::get('/students', $appShellRoute('students'))->name('students');
    Route::get('/plan-creator', $appShellRoute('plan-creator'))->name('plan-creator');
    Route::get('/tasmeeh', $appShellRoute('tasmeeh'))->name('tasmeeh');
    Route::get('/leaderboards', $appShellRoute('leaderboards'))->name('leaderboards');
    Route::get('/grade-items', $appShellRoute('grade-items'))->name('grade-items');

    // Standard Routes
    Route::view('/discipline', 'teacher.discipline')->name('discipline');
    Route::view('/quranic-discipline', 'teacher.quranic-discipline')->name('quranic-discipline');
    Route::view('/commitment', 'shared.commitment', ['role' => 'teacher'])->name('commitment');
    Route::view('/self-program', 'teacher.self-program')->name('self-program');
    Route::view('/self-program-record', 'teacher.self-program-record')->name('self-program-record');
    Route::view('/reports', 'teacher.reports')->name('reports');
    // A named route per report, so each is a link that can be kept and
    // so each has a screen of its own whose permission can be set.
    foreach ([
        'attendance', 'memorization', 'self-program', 'mutun', 'exams',
        'gamification', 'retention', 'family-contact', 'teacher-performance',
        'forms', 'tasks', 'supervision', 'mirsad-summary',
    ] as $report) {
        Route::get('/reports/'.$report, fn () => view('teacher.reports', ['report' => $report]))
            ->name('reports.'.$report);
    }
    Route::view('/student-plans', 'teacher.student-plans')->name('student-plans');
    Route::view('/ode-plans', 'teacher.ode-plans')->name('ode-plans');
    Route::view('/exceeded-limits', 'teacher.exceeded-limits')->name('exceeded-limits');
    Route::view('/pairs', 'teacher.pairs')->name('pairs');
    Route::view('/student-exams', 'teacher.student-exams')->name('student-exams');
    Route::view('/messages', 'teacher.messages')->name('messages');
    Route::view('/forms', 'teacher.forms')->name('forms');
    Route::get('/forms/create', fn () => view('teacher.form-create'))->name('forms.create');
    Route::get('/forms/{id}/edit', fn ($id) => view('teacher.form-edit', ['formId' => $id]))->name('forms.edit');
    Route::get('/forms/{id}/responses', fn ($id) => view('teacher.form-responses', ['formId' => $id]))->name('forms.responses');
    Route::view('/guide', 'shared.guide')->name('guide');

    Route::get('/student-recitation-log/{studentId}', function ($studentId) {
        return view('teacher.student-recitation-log', ['studentId' => $studentId]);
    })->name('student-recitation-log');

    // The tasmeeh card fetches its days as JSON and renders them in the browser.
    Route::get('/tasmeeh/{student}/days', [TasmeehDataController::class, 'days'])->name('tasmeeh.days');
    Route::get('/tasmeeh/{student}/text', [TasmeehDataController::class, 'text'])->name('tasmeeh.text');

    // Grading page route will be mapped to a view wrapper soon, for now just use view
    Route::get('/leaderboards/{id}/grade', function ($id) {
        return view('teacher.leaderboards-grade', ['leaderboardId' => $id]);
    })->name('leaderboards.grade');

    Route::get('/leaderboards/{id}/report', function ($id) {
        return view('teacher.leaderboards-report', ['leaderboardId' => $id]);
    })->name('leaderboards.report');

    Route::get('/student-plans/{id}/print', function ($id) {
        $plan = StudentPlan::with([
            'student.circle',
            'days.fromAyah.surah',
            'days.toAyah.surah',
            'days.reviewFromAyah.surah',
            'days.reviewToAyah.surah',
        ])->findOrFail($id);

        if (! auth()->guard('teacher')->user()->circles->contains($plan->student->circle_id)) {
            abort(403);
        }

        return view('teacher.print-plan', compact('plan'));
    })->name('print-plan');

    Route::get('/student-plans/{id}/download-pdf', function ($id) {
        $plan = StudentPlan::with([
            'student.circle',
            'days.fromAyah.surah',
            'days.toAyah.surah',
            'days.reviewFromAyah.surah',
            'days.reviewToAyah.surah',
        ])->findOrFail($id);

        if (! auth()->guard('teacher')->user()->circles->contains($plan->student->circle_id)) {
            abort(403);
        }

        $pdf = LaravelMpdf::loadView('pdf.student-plan', compact('plan'), [], [
            'format' => 'A4',
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'useSubstitutions' => true,
            'useAdobeCJK' => true,
        ]);

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, 'plan_'.$plan->student->name.'.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    })->name('download-plan-pdf');
});
// A message written to one student by name, and the code that opens his
// account when it was given one. Outside the student's own group, because that
// group is what it stands in front of.
Route::view('/student/notice', 'student.notice')->middleware(['auth:student', 'approved'])->name('student.notice');

Route::middleware(['auth:student', 'student.visits', 'approved', 'password.changed', 'page.enabled', 'surveys.required', 'student.notice'])->prefix('student')->name('student.')->group(function () {
    Route::view('/motivations', 'shared.motivations')->name('motivations');
    Route::view('/my-day', 'shared.my-day')->name('my-day');
    Route::get('/dashboard', fn () => view('student.dashboard'))->name('dashboard');
    Route::view('/self-program', 'student.self-program')->name('self-program');
    Route::view('/self-program-record', 'student.self-program-record')->name('self-program-record');
    Route::view('/library', 'student.library')->name('library');
    Route::view('/plan', 'student.my-plan')->name('plan');
    Route::view('/plan/create', 'student.plan-creator')->name('plan-creator');
    Route::view('/plan/show/{id}', 'student.show-plan')->name('show-plan');

    // A printable plan the student can read and hand in, with each graded day
    // carrying the colour of its grade.
    Route::get('/plan/{kind}/{id}/print', [StudentPlanPrintController::class, 'show'])
        ->whereIn('kind', ['quran', 'ode', 'hadith'])
        ->name('plan.print');
    Route::view('/attendance', 'student.attendance')->name('attendance');
    Route::view('/hifz', 'student.hifz')->name('hifz');
    Route::view('/review', 'student.review')->name('review');
    Route::view('/exams', 'student.exams')->name('exams');
    Route::view('/calendar', 'student.calendar')->name('calendar');
    Route::view('/reports', 'student.reports')->name('reports');
    Route::view('/messages', 'student.messages')->name('messages');
    Route::view('/guide', 'shared.guide')->name('guide');
    Route::get('/settings', function () {
        return view('student.settings-page');
    })->name('settings');
    Route::post('/logout', function (Request $request) {
        auth()->guard('student')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    })->name('logout');
});
Route::view('/student/complete-profile', 'student.complete-profile')->middleware(['auth:student'])->name('student.complete-profile');
Route::view('/teacher/complete-profile', 'teacher.complete-profile')->middleware(['auth:teacher'])->name('teacher.complete-profile');
Route::middleware(['auth:guardian', 'approved', 'password.changed', 'page.enabled', 'surveys.required'])->prefix('parent')->name('guardian.')->group(function () {
    Route::view('/child-day', 'guardian.child-day')->name('child-day');
    Route::get('/dashboard', fn () => view('guardian.dashboard'))->name('dashboard');
    Route::get('/student/{id}', fn ($id) => view('guardian.student', ['studentId' => $id]))->name('student');
    Route::get('/student/{id}/attendance', fn ($id) => view('guardian.student-attendance', ['studentId' => $id]))->name('student.attendance');
    Route::get('/challenges', fn () => view('guardian.challenges'))->name('challenges');
    Route::view('/self-program-progress', 'guardian.self-program-progress')->name('self-program-progress');
    Route::view('/reports', 'guardian.reports')->name('reports');
    // A named route per report, so each is a link that can be kept and
    // so each has a screen of its own whose permission can be set.
    foreach ([
        'attendance', 'memorization', 'self-program', 'mutun', 'exams',
        'gamification', 'retention', 'family-contact', 'teacher-performance',
        'forms', 'tasks', 'supervision', 'mirsad-summary',
    ] as $report) {
        Route::get('/reports/'.$report, fn () => view('guardian.reports', ['report' => $report]))
            ->name('reports.'.$report);
    }
    Route::get('/student/{id}/challenge/create', fn ($id) => view('guardian.create-challenge', ['studentId' => $id]))->name('student.challenge.create');
    Route::view('/messages', 'guardian.messages')->name('messages');
    Route::view('/guide', 'shared.guide')->name('guide');
});

Route::middleware(['auth:staff', 'approved', 'password.changed', 'page.enabled', 'surveys.required'])->prefix('staff')->name('staff.')->group(function () {
    Route::view('/dashboard', 'staff.dashboard')->name('dashboard');
    Route::view('/messages', 'staff.messages')->name('messages');
    Route::view('/guide', 'shared.guide')->name('guide');

    // The screens a custom role is granted. Custom roles all ride this guard —
    // they are bundles of screens rather than areas of the application — so
    // without a way in they could be granted pages and never open one.
    Route::get('/held/{screen}', HeldScreenController::class)
        ->where('screen', '[a-z-]+\\.[a-z.-]+')
        ->name('held');
});

// Magic Link Routes
/**
 * The door an invitation opens.
 *
 * Signed, so the link proves it came from us and stops working on its own; no
 * guard, because the man has no password yet and that is the whole point.
 */
/**
 * Where a person changes the code he was handed for one of his own.
 *
 * Outside every area's own group, because the middleware that sends him here
 * runs inside them all — and a page reached by a redirect must not redirect.
 */
Route::view('/set-password', 'auth.starting-password')
    ->middleware('auth:manager,supervisor,teacher,student,guardian,staff')
    ->name('password.starting');

/**
 * A form answered by somebody with no account.
 *
 * No guard, because the point is that he has none yet — the token is what makes
 * the link unguessable, and the form itself decides whether it is still open.
 */
Route::get('/apply/{token}', function (string $token) {
    $form = Form::where('public_token', $token)->firstOrFail();

    abort_unless($form->isOpenToPublic(), 410, 'انتهى التسجيل في هذا النموذج.');

    return view('public.apply', ['form' => $form]);
})->name('forms.apply');

/**
 * The one link a whole intake is given.
 *
 * Every exam has its own unguessable token, which is right for a form handed to
 * one audience but wrong for a poster: a family should not have to know whether
 * their child sits form A or B, or which battery their grade belongs to. This
 * page asks the one thing that decides it — the grade — and sends each student
 * on to the instrument that fits, so a single «نابغة» link serves them all.
 */
Route::get('/nabigh', fn () => view('public.nabigh'))->name('nabigh');

Route::get('/invitation/{user}', fn (User $user) => view('auth.accept-invitation', ['user' => $user]))
    ->middleware('signed')
    ->name('invitation.accept');

Route::get('/magic/{token}', function ($token) {
    $student = Student::findByAccessToken($token) ?? abort(404);

    auth()->guard('student')->login($student);

    return redirect()->route('student.dashboard');
})->name('magic-link');

Route::get('/teacher-magic/{token}', function ($token) {
    $teacher = Teacher::findByAccessToken($token) ?? abort(404);

    auth()->guard('teacher')->login($teacher);

    if (! $teacher->is_data_completed) {
        return redirect()->route('teacher.complete-profile');
    }

    if (request()->has('redirect')) {
        return redirect()->to(request()->query('redirect'));
    }

    return redirect()->route('teacher.dashboard');
})->name('teacher.magic-link');

Route::get('/supervisor-magic/{token}', function ($token) {
    $supervisor = Supervisor::findByAccessToken($token) ?? abort(404);

    auth()->guard('supervisor')->login($supervisor);

    return redirect()->route('supervisor.dashboard');
})->name('supervisor.magic-link');

Route::get('/guardian-magic/{token}', function ($token) {
    $guardian = Guardian::findByAccessToken($token) ?? abort(404);

    auth()->guard('guardian')->login($guardian);

    // If you add a complete profile step for guardians later, handle it here.
    return redirect()->route('guardian.dashboard');
})->name('guardian.magic-link');

Route::get('/magic/{token}/login-as', function ($token) {
    if (! auth()->guard('teacher')->check()) {
        abort(403);
    }

    $student = Student::findByAccessToken($token) ?? abort(404);
    auth()->guard('student')->login($student);

    return redirect()->route('student.dashboard');
})->name('magic-link.login-as');

Route::get('/f/{slug}', FormSubmit::class)->name('forms.submit');
Route::get('/f/{slug}/{token}', FormReport::class)->name('forms.report');

// Where the survey gate sends anyone who owes a blocking survey. Reachable from
// behind the gate by design — it is the way through it.
Route::get('/surveys/required', function () {
    $user = collect(['manager', 'supervisor', 'teacher', 'student', 'guardian', 'staff'])
        ->map(fn ($guard) => auth()->guard($guard)->user())
        ->first(fn ($candidate) => $candidate !== null);

    abort_unless($user, 403);

    $assignments = FormAssignment::owedBy($user->id)
        ->with('form')
        ->get()
        ->filter(fn ($a) => $a->form?->blocksTheApp())
        ->values();

    // Nothing owed any more — the gate is open, so do not sit on it.
    if ($assignments->isEmpty()) {
        return redirect('/');
    }

    return view('surveys.required', ['assignments' => $assignments]);
})->middleware('auth:manager,supervisor,teacher,student,guardian,staff')->name('surveys.required');
Route::get('/r/circle-report', PublicCircleReport::class)->name('reports.circle')->middleware('signed');
Route::get('/r/coin-redemption', PublicCoinRedemption::class)->name('redemption.circle')->middleware('signed');
Route::get('/r/results-display', PublicResultsDisplay::class)->name('results.display')->middleware('signed');

require __DIR__.'/settings.php';
