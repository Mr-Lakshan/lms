{{-- Switch between quiz and assignment grading. Needs $active ('quizzes'|'assignments'), $quizPending, $assignmentPending. --}}
<div class="inline-flex p-1 bg-gray-100 rounded-lg">
    @foreach([
        'quizzes' => ['label' => 'Quizzes', 'url' => route('admin.grading.index'), 'count' => $quizPending ?? 0],
        'assignments' => ['label' => 'Assignments', 'url' => route('admin.assignments.index'), 'count' => $assignmentPending ?? 0],
    ] as $key => $tab)
    <a href="{{ $tab['url'] }}" class="px-4 py-2 rounded-md text-sm font-medium {{ $active === $key ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
        {{ $tab['label'] }}
        @if($tab['count'])<span class="ml-1 px-1.5 py-0.5 rounded-full text-xs bg-amber-100 text-amber-800">{{ $tab['count'] }}</span>@endif
    </a>
    @endforeach
</div>
