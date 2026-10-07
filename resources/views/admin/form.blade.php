@extends('admin.layout')
@section('title', $definition->title)

@section('content')
    @php($isNew = ! $record->exists)

    <div class="head">
        <h1>{{ $isNew ? 'Новая запись' : $definition->label($record) }} <span class="muted">{{ $definition->title }}</span></h1>
        <a class="btn btn-ghost" href="{{ route('admin.resource.index', $definition->key) }}">К списку</a>
    </div>

    <form class="card form" method="post" enctype="multipart/form-data"
          action="{{ $isNew ? route('admin.resource.store', $definition->key) : route('admin.resource.update', [$definition->key, $record->getKey()]) }}">
        @csrf
        @unless ($isNew)
            @method('put')
        @endunless

        @foreach ($definition->fields as $field)
            @php($name = $field['name'])
            @php($value = $record->{$name})

            <div class="field">
                @if ($field['type'] === 'boolean')
                    <label class="check">
                        <input type="checkbox" name="{{ $name }}" value="1" @checked((bool) $value)>
                        {{ $field['label'] }}
                    </label>

                @elseif ($field['type'] === 'translations')
                    <label>{{ $field['label'] }}</label>
                    <div class="field-row">
                        @foreach (config('jobflow.locales') as $locale)
                            <input type="text" name="{{ $name }}_{{ $locale }}" placeholder="{{ $locale }}"
                                   value="{{ old("{$name}_{$locale}", is_array($value) ? ($value[$locale] ?? '') : '') }}">
                        @endforeach
                    </div>

                @elseif ($field['type'] === 'textarea')
                    <label for="{{ $name }}">{{ $field['label'] }}</label>
                    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $field['rows'] ?? 4 }}">{{ old($name, $value) }}</textarea>

                @elseif ($field['type'] === 'select')
                    <label for="{{ $name }}">{{ $field['label'] }}</label>
                    <select id="{{ $name }}" name="{{ $name }}">
                        @foreach ($field['options'] as $optionValue => $optionLabel)
                            <option value="{{ $optionValue }}" @selected((string) old($name, \App\Admin\AdminView::raw($value)) === (string) $optionValue)>{{ $optionLabel }}</option>
                        @endforeach
                    </select>

                @elseif ($field['type'] === 'relation')
                    <label for="{{ $name }}">{{ $field['label'] }}</label>
                    <select id="{{ $name }}" name="{{ $name }}">
                        <option value="">—</option>
                        @foreach (\App\Admin\AdminView::relationOptions($field) as $optionValue => $optionLabel)
                            <option value="{{ $optionValue }}" @selected((string) old($name, $value) === (string) $optionValue)>{{ $optionLabel }}</option>
                        @endforeach
                    </select>

                @elseif ($field['type'] === 'file')
                    <label for="{{ $name }}">{{ $field['label'] }}</label>
                    <div style="display:flex; align-items:center; gap:10px">
                        {!! \App\Admin\AdminView::filePreview($record, $name) !!}
                        <input id="{{ $name }}" type="file" name="{{ $name }}" accept="{{ $field['accept'] ?? '' }}">
                    </div>
                    <p class="muted">PNG, JPG, WEBP или SVG до {{ (int) (config('jobflow.logo_max_kb') / 1024) }} МБ</p>

                @elseif ($field['type'] === 'list')
                    <label for="{{ $name }}">{{ $field['label'] }}</label>
                    <input id="{{ $name }}" type="text" name="{{ $name }}" value="{{ old($name, is_array($value) ? implode(', ', $value) : $value) }}">

                @elseif ($field['type'] === 'datetime')
                    <label for="{{ $name }}">{{ $field['label'] }}</label>
                    <input id="{{ $name }}" type="datetime-local" name="{{ $name }}"
                           value="{{ old($name, $value ? \Illuminate\Support\Carbon::parse($value)->format('Y-m-d\TH:i') : '') }}">

                @else
                    <label for="{{ $name }}">{{ $field['label'] }}</label>
                    <input id="{{ $name }}" type="{{ $field['type'] === 'number' ? 'number' : ($field['type'] === 'color' ? 'color' : 'text') }}"
                           name="{{ $name }}" value="{{ old($name, \App\Admin\AdminView::raw($value)) }}" @required($field['required'] ?? false)>
                @endif
            </div>
        @endforeach

        <div style="display:flex; gap:10px; align-items:center">
            <button class="btn btn-primary" type="submit">{{ $isNew ? 'Создать' : 'Сохранить' }}</button>

            @if (! $isNew && $definition->canDelete)
                <button class="btn btn-danger" type="submit" form="delete-form"
                        onclick="return confirm('Удалить запись?')">Удалить</button>
            @endif
        </div>
    </form>

    @if (! $isNew && $definition->canDelete)
        <form id="delete-form" method="post" action="{{ route('admin.resource.destroy', [$definition->key, $record->getKey()]) }}">
            @csrf
            @method('delete')
        </form>
    @endif
@endsection
