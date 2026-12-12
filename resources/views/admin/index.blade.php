@extends('admin.layout')
@section('title', $definition->title)

@section('content')
    <div class="head">
        <h1>{{ $definition->title }} <span class="muted">{{ $records->total() }}</span></h1>
        @if ($definition->canCreate)
            <a class="btn btn-primary" href="{{ route('admin.resource.create', $definition->key) }}">Добавить</a>
        @endif
    </div>

    <form class="toolbar" method="get">
        @if ($definition->searchable)
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Поиск: {{ implode(', ', $definition->searchable) }}" style="min-width:260px">
        @endif

        @foreach ($definition->filters as $parameter => $column)
            <select name="{{ $parameter }}" onchange="this.form.submit()">
                <option value="">{{ $parameter }}: все</option>
                @foreach (\App\Admin\AdminView::filterOptions($definition, $column) as $value => $label)
                    <option value="{{ $value }}" @selected(request($parameter) === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        @endforeach

        <button class="btn" type="submit">Показать</button>
        @if (request()->hasAny(array_merge(['q'], array_keys($definition->filters))))
            <a class="btn btn-ghost" href="{{ route('admin.resource.index', $definition->key) }}">Сбросить</a>
        @endif
    </form>

    <div class="card">
        <table>
            <thead>
            <tr>
                @foreach ($definition->columns as $column => $label)
                    <th>{{ $label }}</th>
                @endforeach
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($records as $record)
                <tr>
                    @foreach ($definition->columns as $column => $label)
                        <td>{!! \App\Admin\AdminView::cell($record, $column) !!}</td>
                    @endforeach
                    <td class="actions">
                        @foreach ($definition->actions as $action => $title)
                            {{-- Модель может скрыть неуместную кнопку (например, «Подтвердить» у решённой заявки) --}}
                            @continue(method_exists($record, 'adminActionVisible') && ! $record->adminActionVisible($action))
                            <form method="post" action="{{ route('admin.resource.action', [$definition->key, $record->getKey(), $action]) }}" style="display:inline">
                                @csrf
                                <button class="btn btn-sm" type="submit">{{ $title }}</button>
                            </form>
                        @endforeach

                        @if ($definition->canEdit && $definition->fields)
                            <a class="btn btn-sm" href="{{ route('admin.resource.edit', [$definition->key, $record->getKey()]) }}">Править</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ count($definition->columns) + 1 }}" class="muted">Ничего не найдено</td></tr>
            @endforelse
            </tbody>
        </table>

        <div class="pager">{{ $records->links('admin.pager') }}</div>
    </div>
@endsection
