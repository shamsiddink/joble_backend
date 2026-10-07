{{-- CV GoStaff — «Классика» для PDF (dompdf). Только текст и простая вёрстка — читается ATS-системами. --}}
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<style>
  @page { margin: 36px 44px; }
  body { font-family: "DejaVu Sans", sans-serif; color: #1f2328; font-size: 11px; line-height: 1.5; }
  h1 { font-size: 22px; margin: 0; }
  .headline { color: #4338ca; font-weight: bold; font-size: 13px; margin: 2px 0 6px; }
  .muted { color: #57606a; }
  h2 { font-size: 10px; letter-spacing: 1.5px; text-transform: uppercase; color: #4338ca; border-bottom: 1px solid #e4e6eb; padding-bottom: 4px; margin: 16px 0 8px; }
  .row { width: 100%; }
  .row td { vertical-align: top; padding: 0; }
  .right { text-align: right; white-space: nowrap; }
  ul { margin: 2px 0 8px 14px; padding: 0; }
  .item { margin-bottom: 8px; }
  img.photo { width: 70px; height: 70px; border-radius: 35px; }
</style>
</head>
<body>
@php
  $months = ['янв','фев','мар','апр','май','июн','июл','авг','сен','окт','ноя','дек'];
  $fmt = function ($value) use ($months) {
      if (! $value) return '';
      [$y, $m] = array_pad(explode('-', $value), 2, null);
      return ($m ? $months[(int) $m - 1].' ' : '').$y;
  };
  $period = fn ($start, $end, $current = false) => trim($fmt($start).' — '.($current ? 'н. в.' : $fmt($end)), ' —');
  $lines = fn ($text) => array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/^[-•*]\s*/u', '', $l)), explode("\n", (string) $text))));
  $contacts = array_filter([$cv->email, $cv->phone, $cv->city, $cv->linkedin, $cv->github, $cv->portfolio]);
  $levels = ['native' => 'Родной', 'C2' => 'C2', 'C1' => 'C1', 'B2' => 'B2', 'B1' => 'B1', 'A2' => 'A2', 'A1' => 'A1'];
@endphp

<table class="row"><tr>
  @if ($cv->photo_path && Storage::disk('local')->exists($cv->photo_path))
    <td style="width:84px"><img class="photo" src="data:image/jpeg;base64,{{ base64_encode(Storage::disk('local')->get($cv->photo_path)) }}"></td>
  @endif
  <td>
    <h1>{{ $cv->full_name }}</h1>
    <div class="headline">{{ $cv->headline }}</div>
    <div class="muted">{{ implode('  ·  ', $contacts) }}</div>
  </td>
</tr></table>

@if ($cv->summary)
  <h2>Профессиональное резюме</h2>
  <div>{{ $cv->summary }}</div>
@endif

@if ($cv->experiences->isNotEmpty())
  <h2>Опыт работы</h2>
  @foreach ($cv->experiences as $e)
    <div class="item">
      <table class="row"><tr><td><strong>{{ $e->job_title }}</strong></td><td class="right muted">{{ $period($e->start_month, $e->end_month, $e->is_current) }}</td></tr></table>
      <div class="muted">{{ implode(' · ', array_filter([$e->company, $e->city])) }}</div>
      @if (count($lines($e->description)))
        <ul>@foreach ($lines($e->description) as $line)<li>{{ $line }}</li>@endforeach</ul>
      @endif
    </div>
  @endforeach
@endif

@if ($cv->educations->isNotEmpty())
  <h2>Образование</h2>
  @foreach ($cv->educations as $e)
    <table class="row item"><tr><td><strong>{{ $e->institution }}</strong><br><span class="muted">{{ implode(', ', array_filter([$e->degree, $e->field])) }}</span></td><td class="right muted">{{ $period($e->start_month, $e->end_month) }}</td></tr></table>
  @endforeach
@endif

@if ($cv->skills->isNotEmpty())
  <h2>Навыки</h2>
  <div>{{ $cv->skills->pluck('name')->implode(' · ') }}</div>
@endif

@if ($cv->languages->isNotEmpty())
  <h2>Языки</h2>
  <div>{{ $cv->languages->map(fn ($l) => $l->name.' — '.($levels[$l->level] ?? $l->level))->implode(' · ') }}</div>
@endif

@if ($cv->certifications->isNotEmpty())
  <h2>Сертификаты</h2>
  <ul>@foreach ($cv->certifications as $c)<li><strong>{{ $c->name }}</strong>@if ($c->issuer) <span class="muted">— {{ $c->issuer }}</span>@endif</li>@endforeach</ul>
@endif

@if ($cv->projects->isNotEmpty())
  <h2>Проекты</h2>
  @foreach ($cv->projects as $p)
    <div class="item"><strong>{{ $p->name }}</strong>@if ($p->role) <span class="muted">— {{ $p->role }}</span>@endif<br>{{ $p->description }}</div>
  @endforeach
@endif
</body>
</html>
