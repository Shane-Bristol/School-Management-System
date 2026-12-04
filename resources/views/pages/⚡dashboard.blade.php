<?php

use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    #[Computed]
    public function today(): string
    {
        return now()->format('Y-m-d');
    }

    /* ---------------------------------------------------------------
     | Administrator view
     |---------------------------------------------------------------*/

    #[Computed]
    public function totals(): array
    {
        return [
            'students' => Student::where('status', StudentStatus::Active->value)->count(),
            'classes' => SchoolClass::count(),
            'teachers' => User::where('role', 'teacher')->where('is_active', true)->count(),
        ];
    }

    #[Computed]
    public function attendanceToday(): array
    {
        $counts = Attendance::whereDate('attendance_date', $this->today)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $result = [];

        foreach (AttendanceStatus::cases() as $status) {
            $result[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        $result['marked'] = array_sum($result);

        return $result;
    }

    /**
     * Classes that have active students but no attendance recorded today.
     */
    #[Computed]
    public function classesMissingAttendance()
    {
        return SchoolClass::query()
            ->whereHas('students', fn ($q) => $q->where('status', StudentStatus::Active->value))
            ->whereDoesntHave('students', fn ($q) => $q->whereHas(
                'attendance',
                fn ($a) => $a->whereDate('attendance_date', $this->today),
            ))
            ->orderBy('name')
            ->get(['id', 'name', 'school_year']);
    }

    #[Computed]
    public function recentActivity()
    {
        return AuditLog::with('user:id,name')->orderByDesc('id')->limit(6)->get();
    }

    /* ---------------------------------------------------------------
     | Teacher view: only the classes this teacher is assigned to
     |---------------------------------------------------------------*/

    #[Computed]
    public function myClasses()
    {
        $classes = Auth::user()->classes()
            ->orderBy('school_classes.name')
            ->get(['school_classes.id', 'school_classes.name', 'school_classes.school_year']);

        if ($classes->isEmpty()) {
            return collect();
        }

        $all = Student::whereIn('school_class_id', $classes->pluck('id'))
            ->where('status', StudentStatus::Active->value)
            ->get(['id', 'first_name', 'last_name', 'school_class_id']);

        $byClass = $all->groupBy('school_class_id');

        $records = Attendance::whereDate('attendance_date', $this->today)
            ->whereIn('student_id', $all->pluck('id'))
            ->get(['student_id', 'status'])
            ->keyBy('student_id');

        return $classes->map(function ($class) use ($byClass, $records) {
            $roster = $byClass->get($class->id, collect());

            $absent = $roster
                ->filter(fn ($student) => $records->get($student->id)?->status === AttendanceStatus::Absent)
                ->map(fn ($student) => $student->first_name.' '.$student->last_name)
                ->values()
                ->all();

            return [
                'id' => $class->id,
                'name' => $class->name,
                'year' => $class->school_year,
                'total' => $roster->count(),
                'marked' => $roster->filter(fn ($student) => $records->has($student->id))->count(),
                'absent' => $absent,
            ];
        });
    }
}; ?>

<section class="w-full space-y-8">
    <div>
        <flux:heading size="xl" level="1">
            {{ __('Welcome, :name', ['name' => Str::before(auth()->user()->name, ' ')]) }}
        </flux:heading>
        <flux:text class="mt-1">{{ now()->format('l, j F Y') }}</flux:text>
    </div>

    @if (auth()->user()->isAdmin())
        {{-- Totals --}}
        <div class="grid gap-4 sm:grid-cols-3">
            <a href="{{ route('students.index') }}" wire:navigate class="block rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text>{{ __('Active students') }}</flux:text>
                <p class="text-3xl font-semibold" data-test="stat-students">{{ $this->totals['students'] }}</p>
            </a>
            <a href="{{ route('admin.classes') }}" wire:navigate class="block rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text>{{ __('Classes') }}</flux:text>
                <p class="text-3xl font-semibold" data-test="stat-classes">{{ $this->totals['classes'] }}</p>
            </a>
            <a href="{{ route('admin.users') }}" wire:navigate class="block rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text>{{ __('Active teachers') }}</flux:text>
                <p class="text-3xl font-semibold" data-test="stat-teachers">{{ $this->totals['teachers'] }}</p>
            </a>
        </div>

        {{-- Attendance today --}}
        <div>
            <flux:heading level="2">{{ __('Attendance today') }}</flux:heading>
            <div class="mt-3 grid gap-4 sm:grid-cols-4">
                @foreach (App\Enums\AttendanceStatus::cases() as $status)
                    <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                        <flux:text>{{ ucfirst($status->value) }}</flux:text>
                        <p class="text-3xl font-semibold" data-test="att-{{ $status->value }}">{{ $this->attendanceToday[$status->value] }}</p>
                    </div>
                @endforeach
            </div>
            <flux:text class="mt-2">
                {{ __(':marked of :total active students marked so far.', [
                    'marked' => $this->attendanceToday['marked'],
                    'total' => $this->totals['students'],
                ]) }}
            </flux:text>
        </div>

        {{-- Classes still to do --}}
        <div>
            <flux:heading level="2">{{ __('Attendance still to record') }}</flux:heading>

            @if (now()->isWeekend())
                <flux:text class="mt-2">{{ __('No attendance is expected on weekends.') }}</flux:text>
            @elseif ($this->classesMissingAttendance->isEmpty())
                <flux:text class="mt-2">{{ __('Every class with students has attendance recorded today.') }}</flux:text>
            @else
                <ul class="mt-2 space-y-1">
                    @foreach ($this->classesMissingAttendance as $class)
                        <li wire:key="missing-{{ $class->id }}">
                            <a href="{{ route('attendance.index', ['classId' => $class->id]) }}" wire:navigate class="underline">
                                {{ $class->name }} ({{ $class->school_year }})
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Recent activity --}}
        <div>
            <div class="flex items-center justify-between">
                <flux:heading level="2">{{ __('Recent activity') }}</flux:heading>
                <flux:link :href="route('admin.audit-log')" wire:navigate>{{ __('View full audit log') }}</flux:link>
            </div>

            @forelse ($this->recentActivity as $entry)
                <div wire:key="activity-{{ $entry->id }}" class="mt-2 text-sm">
                    <span class="font-medium">{{ $entry->user?->name ?? __('System or removed user') }}</span>
                    {{ $entry->action }} {{ $entry->subjectLabel() }}
                    <span class="text-zinc-500">· {{ $entry->created_at?->format('j M, H:i') }}</span>
                </div>
            @empty
                <flux:text class="mt-2">{{ __('Nothing has happened yet.') }}</flux:text>
            @endforelse
        </div>
    @else
        {{-- Teacher view --}}
        @if ($this->myClasses->isEmpty())
            <flux:text>{{ __('You are not assigned to any classes yet. An administrator can assign you.') }}</flux:text>
        @else
            <div>
                <flux:heading level="2">{{ __('Your classes today') }}</flux:heading>

                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    @foreach ($this->myClasses as $class)
                        <div wire:key="class-{{ $class['id'] }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <flux:heading>{{ $class['name'] }}</flux:heading>
                                    <flux:text>{{ $class['year'] }}</flux:text>
                                </div>

                                @if ($class['total'] === 0)
                                    <flux:badge>{{ __('No students') }}</flux:badge>
                                @elseif ($class['marked'] >= $class['total'])
                                    <flux:badge color="green">{{ __('Done') }}</flux:badge>
                                @elseif ($class['marked'] === 0)
                                    <flux:badge color="amber">{{ __('Not taken') }}</flux:badge>
                                @else
                                    <flux:badge color="amber">{{ __('Partly done') }}</flux:badge>
                                @endif
                            </div>

                            <p class="mt-3 text-sm" data-test="class-{{ $class['id'] }}-progress">{{ $class['marked'] }} of {{ $class['total'] }} marked</p>

                            @if ($class['absent'] !== [])
                                <p class="mt-1 text-sm">
                                    <span class="font-medium">{{ __('Absent:') }}</span>
                                    {{ implode(', ', $class['absent']) }}
                                </p>
                            @endif

                            <div class="mt-3">
                                <flux:button size="sm" :href="route('attendance.index', ['classId' => $class['id']])" wire:navigate>
                                    {{ __('Take attendance') }}
                                </flux:button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif
</section>
