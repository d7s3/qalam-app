<?php

namespace App\Livewire\Manager;

use App\Concerns\CopiesStudentMagicLinks;
use App\Models\Circle;
use App\Models\Guardian;
use App\Models\Student;
use App\Support\Scope;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class Students extends Component
{
    use CopiesStudentMagicLinks, WithPagination;

    public $circles;

    public string $name = '';

    public string $email = '';

    public string $national_id = '';

    public $circle_id = null;

    #[Locked]
    public $editingStudentId = null;

    public string $search = '';

    public string $statusFilter = 'all';

    public string $circleFilter = '';

    public string $guardianFilter = 'all';

    public $guardiansList = [];

    public $guardian_id = null;

    public string $editJoinedAt = '';

    /**
     * The student records this reader may act on. The lists were already
     * narrowed to the reader's reach; every id that arrives with a button —
     * approve, edit, save, reset a link, delete — is looked up through here too,
     * so a programme's manager cannot reach into the next programme by id.
     *
     * @return Builder<Student>
     */
    private function reachable()
    {
        return Scope::forRole('manager')->applyToStudents(Student::query());
    }

    public function mount()
    {
        $this->circles = Scope::forRole('manager')->applyToCircles(Circle::with('stage'))->get();
        $this->guardiansList = Guardian::whereRoleState(fn ($q) => $q->where('is_approved', true))->get();
    }

    protected function selectableStudentsQuery()
    {
        return Scope::forRole('manager')->applyToStudents(Student::query());
    }

    protected function filteredStudentsQuery()
    {
        // A man over one programme names its boys and no others.
        $query = Scope::forRole('manager')->applyToStudents(Student::with(['circle.stage', 'guardian']));

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('name', 'like', '%'.$this->search.'%')
                    ->orWhere('email', 'like', '%'.$this->search.'%');
            });
        }

        if ($this->statusFilter === 'pending') {
            $query->whereRoleState(fn ($q) => $q->where('is_approved', false));
        } elseif ($this->statusFilter === 'approved') {
            $query->whereRoleState(fn ($q) => $q->where('is_approved', true));
        }

        if ($this->circleFilter) {
            $query->where('circle_id', $this->circleFilter);
        }

        if ($this->guardianFilter !== 'all') {
            $query->where('guardian_id', $this->guardianFilter);
        }

        return $query->latest();
    }

    public function updatedSearch()
    {
        $this->resetSelectAllToggle();
        $this->resetPage();
    }

    public function updatedStatusFilter()
    {
        $this->resetSelectAllToggle();
        $this->resetPage();
    }

    public function updatedCircleFilter()
    {
        $this->resetSelectAllToggle();
        $this->resetPage();
    }

    public function updatedGuardianFilter()
    {
        $this->resetSelectAllToggle();
        $this->resetPage();
    }

    public function approve($id)
    {
        $student = $this->reachable()->find($id);

        if (! $student) {
            Flux::toast(__('الطالب غير موجود'), variant: 'danger');

            return;
        }

        if (! $student->hasNationalId()) {
            Flux::toast(__(Student::NATIONAL_ID_MISSING), variant: 'danger');

            return;
        }

        $student->update([
            'is_approved' => 1,
            'approved_by' => auth()->id(),
        ]);

        Flux::toast(__('تمت الموافقة على الطالب بنجاح'), variant: 'success');
    }

    public $viewingStudent = null;

    public $stats = [];

    public function edit($id)
    {
        $this->viewingStudent = $this->reachable()->with([
            'circle.stage',
            'guardian',
            'plans' => function ($q) {
                $q->latest();
            },
            'attendances',
            'statusHistories',
        ])->find($id);

        if (! $this->viewingStudent) {
            Flux::toast(__('الطالب غير موجود'), variant: 'danger');

            return;
        }

        $this->editingStudentId = $this->viewingStudent->id;
        $this->name = $this->viewingStudent->name;
        $this->email = $this->viewingStudent->email;
        $this->national_id = (string) $this->viewingStudent->national_id;
        $this->circle_id = $this->viewingStudent->circle_id;
        $this->guardian_id = $this->viewingStudent->guardian_id;
        $this->editJoinedAt = $this->viewingStudent->joined_at ? $this->viewingStudent->joined_at->format('Y-m-d') : '';

        $this->stats = [
            'present' => $this->viewingStudent->attendances->where('status', 'present')->count(),
            'absent' => $this->viewingStudent->attendances->where('status', 'absent')->count(),
            'late' => $this->viewingStudent->attendances->where('status', 'late')->count(),
        ];

        Flux::modal('student-modal')->show();
    }

    public function save()
    {
        $this->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$this->editingStudentId,
            'national_id' => 'nullable|digits:10',
            'circle_id' => 'nullable|exists:circles,id',
            'guardian_id' => 'nullable|exists:users,id',
            'editJoinedAt' => 'nullable|date',
        ]);

        $this->reachable()->findOrFail($this->editingStudentId)->update([
            'name' => $this->name,
            'email' => $this->email,
            'national_id' => $this->national_id ?: null,
            'circle_id' => $this->circle_id,
            'guardian_id' => $this->guardian_id,
            'joined_at' => $this->editJoinedAt ?: null,
        ]);

        Flux::toast(__('تم تحديث بيانات الطالب بنجاح'), variant: 'success');
        $this->reset(['name', 'email', 'national_id', 'circle_id', 'guardian_id', 'editJoinedAt', 'editingStudentId']);
        Flux::modal('student-modal')->close();
    }

    #[On('student-status-updated')]
    public function refreshViewingStudent()
    {
        if ($this->viewingStudent) {
            $this->edit($this->viewingStudent->id);
        }
    }

    public function resetToken($id)
    {
        $student = $this->reachable()->find($id);
        if ($student) {
            $student->update([
                'access_token' => Str::random(32),
            ]);
            if ($this->viewingStudent && $this->viewingStudent->id === $student->id) {
                $this->viewingStudent->access_token = $student->access_token;
            }
            Flux::toast(__('تم إنشاء رابط الدخول بنجاح'), variant: 'success');
        }
    }

    public function delete($id)
    {
        $student = $this->reachable()->findOrFail($id);
        $student->delete();
        Flux::toast(__('تم حذف الطالب بنجاح'), variant: 'success');
    }

    public function cancel()
    {
        $this->reset(['name', 'email', 'national_id', 'circle_id', 'guardian_id', 'editingStudentId']);
    }

    public function render()
    {
        return view('livewire.manager.students', [
            'students' => $this->filteredStudentsQuery()->paginate(20),
            'selectedMagicLinksText' => $this->buildSelectedMagicLinksText(),
            'selectedOutsideFilters' => $this->selectedOutsideFiltersCount(),
        ]);
    }
}
