{{-- Radio cards for the built-in templates. $selected: the checked template key. --}}
@foreach (\App\Utilities\PostalLabels::TEMPLATES as $key => $config)
    <div class="sm:col-span-2 rounded-lg cursor-pointer text-center py-2 px-2">
        <label class="cursor-pointer" for="postal-label-template-{{ $key }}">
            <div class="flex flex-col items-center">
                <img src="{{ asset('public/img/postal_label_templates/' . $key . '.png') }}" class="h-60 my-3 border border-gray-200 rounded-md" alt="{{ \App\Utilities\PostalLabels::templateName($key) }}" />

                <div class="flex items-center space-x-2 rtl:space-x-reverse">
                    <input type="radio" id="postal-label-template-{{ $key }}" name="template" value="{{ $key }}" v-model="form.template" @if ($selected === $key) checked="checked" @endif>
                    <span>{{ \App\Utilities\PostalLabels::templateName($key) }}</span>
                </div>

                <span class="text-xs text-gray-500 mt-1">
                    {{ $config['paper'] }} · {{ trans('postal_labels.per_page', ['count' => $config['per_page']]) }}
                </span>
            </div>
        </label>
    </div>
@endforeach
