@extends('layouts.app')

@section('content')
<style nonce="{{ $cspNonce }}">
    .food-min-w-0 { min-width: 0; }
</style>
<div class="p-4 pb-24">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h2 class="text-xl font-bold text-gray-800 dark:text-gray-100">{{ __('messages.saved_foods') !== 'messages.saved_foods' ? __('messages.saved_foods') : 'Saved Foods' }}</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ __('messages.saved_foods_sub') !== 'messages.saved_foods_sub' ? __('messages.saved_foods_sub') : 'Quick-select regular meals & snacks' }}</p>
        </div>
        <button type="button" id="openAddFoodBtn" class="bg-emerald-500 hover:bg-emerald-600 text-white p-2 rounded-full shadow-md transition-colors" aria-label="Add Food">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
        </button>
    </div>

    @if(session('success'))
        <div class="bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 p-3 rounded-xl mb-4 text-sm text-center font-medium">
            {{ session('success') }}
        </div>
    @endif
    @if($errors->any())
        <div class="bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300 p-3 rounded-xl mb-4 text-sm text-center font-medium">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="space-y-3">
        @forelse($foods as $food)
            @php
                $slotInfo = $food->default_slot && isset($mealSlots[$food->default_slot]) ? $mealSlots[$food->default_slot] : null;
            @endphp
            <div class="bg-white dark:bg-gray-800 p-4 rounded-xl shadow-sm border border-gray-100 dark:border-gray-700 flex justify-between items-center {{ $food->is_active ? '' : 'opacity-60' }}">
                <div class="flex items-center gap-3 food-min-w-0">
                    <div class="w-10 h-10 bg-emerald-50 dark:bg-emerald-900/30 rounded-full flex items-center justify-center text-xl shrink-0">
                        {{ $food->icon ?: '🍽️' }}
                    </div>
                    <div class="food-min-w-0">
                        <h3 class="text-base font-bold text-gray-800 dark:text-gray-100 truncate">{{ $food->name }}</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 flex flex-wrap items-center gap-1.5">
                            @if($food->default_portion)
                                <span>{{ $food->default_portion }}</span>
                            @endif
                            @if($slotInfo)
                                <span class="text-emerald-600 dark:text-emerald-400 font-medium">· {{ $slotInfo['icon'] }} {{ __($slotInfo['label_key']) !== $slotInfo['label_key'] ? __($slotInfo['label_key']) : $slotInfo['default_label'] }}</span>
                            @endif
                            @if($food->calories !== null)
                                <span class="text-orange-500 font-medium">· {{ round($food->calories) }} kcal</span>
                            @endif
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <form action="{{ route('foods.toggle', $food->id) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="px-2 py-1.5 rounded-lg text-xs font-semibold {{ $food->is_active ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-300' }}">
                            {{ $food->is_active ? 'Active' : 'Off' }}
                        </button>
                    </form>

                    <button type="button"
                        class="edit-food-btn text-blue-500 hover:text-blue-600 p-2 bg-blue-50 dark:bg-blue-900/20 rounded-lg transition"
                        data-id="{{ $food->id }}"
                        data-name="{{ $food->name }}"
                        data-icon="{{ $food->icon ?? '' }}"
                        data-slot="{{ $food->default_slot ?? '' }}"
                        data-portion="{{ $food->default_portion ?? '' }}"
                        data-calories="{{ $food->calories ?? '' }}"
                        data-protein="{{ $food->protein ?? '' }}"
                        data-carbs="{{ $food->carbs ?? '' }}"
                        data-fats="{{ $food->fats ?? '' }}"
                        aria-label="Edit {{ $food->name }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                    </button>

                    <form action="{{ route('foods.destroy', $food->id) }}" method="POST" class="delete-food-form">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-red-500 hover:text-red-600 p-2 bg-red-50 dark:bg-red-900/20 rounded-lg transition" aria-label="Delete {{ $food->name }}">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        </button>
                    </form>
                </div>
            </div>
        @empty
            <div class="text-center py-10 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700">
                <span class="text-4xl">🍽️</span>
                <p class="text-gray-500 dark:text-gray-400 mt-2 text-sm">No saved foods yet.<br>Click the + button to add your regular meals & snacks.</p>
            </div>
        @endforelse
    </div>
</div>

<div id="foodModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-[60] flex items-end justify-center sm:items-center p-4 transition-opacity">
    <div class="bg-white dark:bg-gray-800 rounded-2xl w-full max-w-md overflow-hidden transform transition-all flex flex-col shadow-2xl">
        <div class="p-4 border-b border-gray-100 dark:border-gray-700 flex justify-between items-center bg-gray-50 dark:bg-gray-800/80">
            <h3 id="foodModalTitle" class="text-lg font-bold text-gray-900 dark:text-white">Add Saved Food</h3>
            <button type="button" id="closeFoodModalBtn" class="text-gray-400 hover:text-gray-600 transition" aria-label="Close">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>

        <form id="foodForm" action="{{ route('foods.store') }}" method="POST" class="p-5 space-y-4">
            @csrf
            <input type="hidden" name="_method" id="foodFormMethod" value="POST">

            <div class="flex gap-3">
                <div class="w-1/4">
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Icon</label>
                    <input type="text" name="icon" id="foodIcon" placeholder="🍚" class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                </div>
                <div class="w-3/4">
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Food Name</label>
                    <input type="text" name="name" id="foodName" placeholder="e.g. ভাত, রুটি, চা" required class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Usual Meal Slot</label>
                    <select name="default_slot" id="foodSlot" class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <option value="">Any Slot</option>
                        @foreach($mealSlots as $slotKey => $slotMeta)
                            <option value="{{ $slotKey }}">{{ $slotMeta['icon'] }} {{ __($slotMeta['label_key']) !== $slotMeta['label_key'] ? __($slotMeta['label_key']) : $slotMeta['default_label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Default Portion (Optional)</label>
                    <input type="text" name="default_portion" id="foodPortion" placeholder="e.g. ১ প্লেট, ১ কাপ" class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Calories (Optional)</label>
                    <input type="number" step="any" min="0" name="calories" id="foodCalories" placeholder="kcal" class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Protein g (Optional)</label>
                    <input type="number" step="any" min="0" name="protein" id="foodProtein" placeholder="g" class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Carbs g (Optional)</label>
                    <input type="number" step="any" min="0" name="carbs" id="foodCarbs" placeholder="g" class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Fats g (Optional)</label>
                    <input type="number" step="any" min="0" name="fats" id="foodFats" placeholder="g" class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                </div>
            </div>

            <button type="submit" id="foodSubmitBtn" class="w-full bg-emerald-500 hover:bg-emerald-600 text-white font-bold py-3.5 rounded-xl transition-colors mt-2 shadow-md">
                Save Food
            </button>
        </form>
    </div>
</div>

<script nonce="{{ $cspNonce }}">
(function () {
    const modal = document.getElementById('foodModal');
    const form = document.getElementById('foodForm');
    const methodInput = document.getElementById('foodFormMethod');
    const title = document.getElementById('foodModalTitle');
    const submitBtn = document.getElementById('foodSubmitBtn');

    function resetFoodForm() {
        title.innerText = 'Add Saved Food';
        form.action = '{{ route('foods.store') }}';
        methodInput.value = 'POST';
        document.getElementById('foodIcon').value = '';
        document.getElementById('foodName').value = '';
        document.getElementById('foodSlot').value = '';
        document.getElementById('foodPortion').value = '';
        document.getElementById('foodCalories').value = '';
        document.getElementById('foodProtein').value = '';
        document.getElementById('foodCarbs').value = '';
        document.getElementById('foodFats').value = '';
        submitBtn.innerText = 'Save Food';
    }

    document.getElementById('openAddFoodBtn').addEventListener('click', function () {
        resetFoodForm();
        modal.classList.remove('hidden');
    });

    document.getElementById('closeFoodModalBtn').addEventListener('click', function () {
        modal.classList.add('hidden');
        resetFoodForm();
    });

    document.querySelectorAll('.edit-food-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            title.innerText = 'Edit Saved Food';
            form.action = '/foods/' + btn.dataset.id;
            methodInput.value = 'PUT';
            document.getElementById('foodName').value = btn.dataset.name || '';
            document.getElementById('foodIcon').value = btn.dataset.icon || '';
            document.getElementById('foodSlot').value = btn.dataset.slot || '';
            document.getElementById('foodPortion').value = btn.dataset.portion || '';
            document.getElementById('foodCalories').value = btn.dataset.calories || '';
            document.getElementById('foodProtein').value = btn.dataset.protein || '';
            document.getElementById('foodCarbs').value = btn.dataset.carbs || '';
            document.getElementById('foodFats').value = btn.dataset.fats || '';
            submitBtn.innerText = 'Update Food';
            modal.classList.remove('hidden');
        });
    });

    document.querySelectorAll('.delete-food-form').forEach(function (delForm) {
        delForm.addEventListener('submit', function (event) {
            event.preventDefault();
            Swal.fire({
                title: 'Are you sure?',
                text: 'This removes the food from your quick-select list (past meal logs stay intact).',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Yes, remove it!'
            }).then(function (result) {
                if (result.isConfirmed) {
                    delForm.submit();
                }
            });
        });
    });
})();
</script>
@endsection
