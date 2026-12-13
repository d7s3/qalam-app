<?php

namespace App\Services\Reports;

use App\Models\Student;
use App\Services\CircleReportService;
use App\Services\CommitmentService;
use App\Support\HijriDate;
use App\Support\StudentStatus;

/**
 * The period's summary that Mirsad, the association's student-records
 * platform, imports and matches by national id.
 *
 * Its columns are a contract with Mirsad rather than a table to read: one row
 * per student, the headings word for word, and an empty cell — never a nought —
 * where there was nothing to measure. Each figure is taken from what already
 * measures it (the attendance report's days, the plan bar, the examinations
 * report), so the file cannot disagree with the screens.
 */
class MirsadSummaryReport implements Report
{
    public const KEY = 'mirsad-summary';

    public function __construct(
        private ExamsReport $exams,
        private CommitmentService $commitment,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'ملخص الفترة لمِرصَد';
    }

    public function description(): string
    {
        return 'ملف يستورده مِرصَد: لكل طالب حضوره وإنجاز خطته ومتوسط اختباراته في الفترة.';
    }

    /**
     * Mirsad reads one student to a row, so there is nothing to gather by.
     *
     * @return array<string, string>
     */
    public function groupings(): array
    {
        return [ReportQuery::BY_STUDENT => ReportQuery::groupings()[ReportQuery::BY_STUDENT]];
    }

    public function run(ReportQuery $query): ReportResult
    {
        $students = $query->students();
        $attendance = CircleReportService::build($students, $query->from, $query->to)['perStudent']
            ->keyBy(fn (array $row) => $row['student']->id);
        $exams = $this->exams->measureAll($students, $query);
        $bars = $this->commitment->forStudents($students, $query->from, $query->to);

        $rows = $students->map(function (Student $student) use ($query, $attendance, $exams, $bars) {
            $days = $attendance[$student->id];
            $sat = $exams[$student->id]['sat'] ?? 0;

            return [
                // An Arabic keyboard writes ١٠٢٣; Mirsad matches on 1023.
                'national_id' => preg_replace('/\D/', '', HijriDate::digits((string) $student->national_id)),
                'name' => $student->name,
                'programme' => $query->programme ?: ($student->circle?->stage?->name ?? $student->stage?->name ?? ''),
                'period' => (string) $query->period,
                'date' => $query->to->toDateString(),
                'source' => 'منصة قلم',
                'scheduled' => $days['expected_days'] ?: '',
                'attended' => $days['expected_days'] ? $days['present'] + $days['late'] : '',
                'achievement' => $bars[$student->id]['plan']['percent'] ?? '',
                'exams' => $sat > 0 ? round($exams[$student->id]['score_sum'] / $sat, 2) : '',
                // No status of ours says he finished, so «أتم» is never written.
                'status' => match (StudentStatus::tryFrom((string) $student->status)) {
                    StudentStatus::Active => 'منتظم',
                    StudentStatus::Left => 'انسحب',
                    default => '',
                },
            ];
        })->all();

        return new ReportResult(
            title: $this->label(),
            subtitle: 'من '.HijriDate::withGregorian($query->from).' إلى '.HijriDate::withGregorian($query->to),
            columns: [
                ['key' => 'national_id', 'label' => 'رقم الهوية'],
                ['key' => 'name', 'label' => 'الاسم'],
                ['key' => 'programme', 'label' => 'البرنامج'],
                ['key' => 'period', 'label' => 'الفترة'],
                ['key' => 'date', 'label' => 'تاريخ الملخص'],
                ['key' => 'source', 'label' => 'المصدر'],
                ['key' => 'scheduled', 'label' => 'الحصص المقررة', 'numeric' => true],
                ['key' => 'attended', 'label' => 'الحصص المحضورة', 'numeric' => true],
                ['key' => 'achievement', 'label' => 'نسبة الإنجاز', 'numeric' => true],
                ['key' => 'exams', 'label' => 'متوسط الاختبارات', 'numeric' => true],
                ['key' => 'status', 'label' => 'الحالة'],
            ],
            rows: $rows,
            forImport: true,
        );
    }
}
