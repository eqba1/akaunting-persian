<x-layouts.admin>
    <x-slot name="title">{{ trans('cheques::general.buttons.new_book') }}</x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')
        @include('cheques::partials.errors')

        <form method="POST" action="{{ route('cheques.cheque-books.store') }}" class="chq-card">
            @csrf
            <div class="chq-grid">
                <div class="chq-field">
                    <label>{{ trans('cheques::general.kinds.bank') }} <span class="req">*</span></label>
                    <select name="account_id" class="chq-input" required>
                        @foreach ($banks as $id => $name)
                            <option value="{{ $id }}" @selected(old('account_id') == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.serial_start') }} <span class="req">*</span></label>
                    <input type="text" inputmode="numeric" name="serial_start" class="chq-input" value="{{ old('serial_start') }}" required>
                </div>
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.leaves_count') }} <span class="req">*</span></label>
                    <input type="number" min="1" max="500" name="leaves_count" class="chq-input" value="{{ old('leaves_count', 25) }}" required>
                </div>
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.received_at') }} <span class="req">*</span></label>
                    <input type="text" name="received_at" class="chq-input chq-jdate" autocomplete="off" value="{{ company_date_input(old('received_at', now())) }}" required>
                </div>
                <div class="chq-field" style="grid-column:1/-1">
                    <label>{{ trans('cheques::general.fields.sayad_ids') }}</label>
                    <textarea name="sayad_ids" class="chq-input" style="direction:ltr">{{ old('sayad_ids') }}</textarea>
                </div>
                <div class="chq-field" style="grid-column:1/-1">
                    <label>{{ trans('cheques::general.fields.description') }}</label>
                    <textarea name="description" class="chq-input">{{ old('description') }}</textarea>
                </div>
            </div>
            <div class="chq-actions" style="margin-top:14px">
                <button type="submit" class="chq-btn chq-btn-primary">{{ trans('cheques::general.buttons.save') }}</button>
                <a href="{{ route('cheques.cheque-books.index') }}" class="chq-btn">{{ trans('general.cancel') }}</a>
            </div>
        </form>
    </x-slot>
</x-layouts.admin>
