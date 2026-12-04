<?php

use App\Models\Subject;
use App\Support\AuditLogger;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Subjects')] class extends Component {
    public string $name = '';

    public function mount(): void
    {
        Gate::authorize('manage-users');
    }

    #[Computed]
    public function subjects()
    {
        return Subject::orderBy('name')->get();
    }

    public function createSubject(): void
    {
        Gate::authorize('create', Subject::class);

        $this->name = trim($this->name);

        $this->validate([
            'name' => [
                'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) {
                    // Checked in code so "maths" and "Maths" count as the same subject on any database.
                    if (Subject::whereRaw('LOWER(name) = ?', [Str::lower((string) $value)])->exists()) {
                        $fail(__('That subject already exists.'));
                    }
                },
            ],
        ]);

        $subject = Subject::create(['name' => $this->name])->refresh();

        AuditLogger::record('created', $subject, null, ['name' => $subject->name]);

        $this->reset('name');
        unset($this->subjects);

        Flux::toast(variant: 'success', text: __('Subject added.'));
    }

    public function toggleActive(int $subjectId): void
    {
        Gate::authorize('manage-users');

        $subject = Subject::findOrFail($subjectId);

        Gate::authorize('update', $subject);

        $old = ['is_active' => $subject->is_active];

        $subject->forceFill(['is_active' => ! $subject->is_active])->save();

        AuditLogger::record(
            $subject->is_active ? 'enabled' : 'disabled',
            $subject,
            $old,
            ['is_active' => $subject->is_active],
        );

        unset($this->subjects);

        Flux::toast(
            variant: 'success',
            text: $subject->is_active ? __('Subject enabled.') : __('Subject disabled.'),
        );
    }
}; ?>

<section class="w-full">
    <flux:heading size="xl" level="1">{{ __('Subjects') }}</flux:heading>
    <flux:text class="mt-2">
        {{ __('The subjects teachers enter scores for. Subjects are disabled, never deleted, because grades refer to them.') }}
    </flux:text>

    <form wire:submit="createSubject" class="my-6 max-w-lg space-y-4">
        <flux:input wire:model="name" :label="__('Subject name')" type="text" required placeholder="Mathematics" autocomplete="off" />

        <flux:button variant="primary" type="submit" data-test="create-subject-button">
            {{ __('Add subject') }}
        </flux:button>
    </form>

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm text-left">
            <thead class="border-b border-zinc-200 dark:border-zinc-700">
                <tr>
                    <th class="py-2 pr-4 font-medium">{{ __('Subject') }}</th>
                    <th class="py-2 pr-4 font-medium">{{ __('Status') }}</th>
                    <th class="py-2 font-medium"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->subjects as $subject)
                    <tr wire:key="subject-{{ $subject->id }}" class="border-b border-zinc-100 dark:border-zinc-800">
                        <td class="py-2 pr-4">{{ $subject->name }}</td>
                        <td class="py-2 pr-4">
                            @if ($subject->is_active)
                                <flux:badge color="green">{{ __('Active') }}</flux:badge>
                            @else
                                <flux:badge color="zinc">{{ __('Disabled') }}</flux:badge>
                            @endif
                        </td>
                        <td class="py-2 text-right">
                            <flux:button size="sm" wire:click="toggleActive({{ $subject->id }})">
                                {{ $subject->is_active ? __('Disable') : __('Enable') }}
                            </flux:button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="py-4">
                            <flux:text>{{ __('No subjects yet.') }}</flux:text>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
