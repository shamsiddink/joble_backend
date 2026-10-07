@extends('admin.layout')
@section('title', 'Сводка')

@section('content')
    <div class="head"><h1>Сводка</h1></div>

    <div class="cards">
        @foreach ($cards as $card)
            <a class="card" href="{{ $card['href'] }}">
                <div class="value">{{ number_format($card['value'], 0, ',', ' ') }}</div>
                <div class="label">{{ $card['label'] }}</div>
            </a>
        @endforeach
    </div>

    <div class="card" style="margin-bottom:18px">
        <div style="padding:14px 16px; border-bottom:1px solid var(--line); font-weight:600">Ждут модерации</div>
        <table>
            <tbody>
            @forelse ($moderation as $offer)
                <tr>
                    <td><a href="{{ route('admin.resource.edit', ['offers', $offer->id]) }}">{{ $offer->title }}</a></td>
                    <td class="muted">{{ $offer->company?->name }}</td>
                    <td class="muted">{{ $offer->updated_at?->diffForHumans() }}</td>
                    <td class="actions">
                        <form method="post" action="{{ route('admin.resource.action', ['offers', $offer->id, 'approve']) }}" style="display:inline">
                            @csrf
                            <button class="btn btn-sm" type="submit">Опубликовать</button>
                        </form>
                        <form method="post" action="{{ route('admin.resource.action', ['offers', $offer->id, 'reject']) }}" style="display:inline">
                            @csrf
                            <button class="btn btn-sm btn-danger" type="submit">Отклонить</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td class="muted">Очередь пуста</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <div style="padding:14px 16px; border-bottom:1px solid var(--line); font-weight:600">Последние действия</div>
        <table>
            <tbody>
            @foreach ($audit as $entry)
                <tr>
                    <td class="muted">{{ $entry->created_at?->format('d.m.Y H:i') }}</td>
                    <td>{{ $entry->action }}</td>
                    <td class="muted">{{ $entry->entity_type }} #{{ $entry->entity_id }}</td>
                    <td class="muted">{{ $entry->actor?->email ?? 'система' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
