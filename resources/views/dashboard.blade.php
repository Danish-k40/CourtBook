@php
    use App\Support\Time;
    use Carbon\CarbonImmutable;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CourtBook · Dashboard</title>
    <style>
        :root { --ink: #191919; --muted: #666; --line: #e6e6e6; --page: #f6f7f9; --card: #fff; --blue: #257de0; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: var(--page); color: var(--ink); }
        .wrap { max-width: 960px; margin: 0 auto; padding: 24px 20px 48px; }
        h1 { font-size: 22px; margin: 0; }
        h2 { font-size: 16px; margin: 0 0 4px; }
        .muted { color: var(--muted); font-size: 13px; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 10px; padding: 18px 20px; margin-top: 16px; }

        form { display: flex; gap: 12px; align-items: end; flex-wrap: wrap; margin-top: 16px; }
        label { display: grid; gap: 4px; font-size: 13px; color: var(--muted); }
        input, button { font: inherit; padding: 7px 10px; border: 1px solid var(--line); border-radius: 6px; background: #fff; }
        button { background: var(--blue); border-color: var(--blue); color: #fff; cursor: pointer; }

        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { text-align: left; padding: 9px 8px; border-bottom: 1px solid var(--line); }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: var(--muted); font-weight: 600; }
        tr:last-child td { border-bottom: 0; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }

        .count { display: flex; align-items: center; gap: 10px; }
        .count .bar { height: 10px; background: var(--blue); border-radius: 0 4px 4px 0; }
        .count span { font-variant-numeric: tabular-nums; min-width: 22px; }

        .badge { display: inline-block; width: 26px; text-align: center; border-radius: 4px; font-weight: 700; font-size: 13px; padding: 1px 0; }
        .cat-A { background: #1757ac; color: #fff; }
        .cat-B { background: #257de0; color: #fff; }
        .cat-C { background: #9dc8f7; color: #191919; }
        .cat-D { background: #e6e6e6; color: #191919; }

        .two { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        @media (max-width: 700px) { .two { grid-template-columns: 1fr; } }
        .empty { color: var(--muted); padding: 12px 0 0; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>CourtBook Dashboard</h1>
    <div class="muted">Confirmed bookings only · times in venue local time (Asia/Kolkata)</div>

    <form method="get" action="{{ route('dashboard') }}">
        <label>Report month <input type="month" name="month" value="{{ $month->format('Y-m') }}"></label>
        <label>Bookings on <input type="date" name="date" value="{{ $date }}"></label>
        <button type="submit">Show</button>
    </form>

    {{-- API 3: performance & ranking --}}
    <section class="card">
        <h2>Venue ranking — {{ $month->format('F Y') }}</h2>
        <div class="muted">
            Category: <span class="badge cat-A">A</span> more than 15 ·
            <span class="badge cat-B">B</span> 10–15 ·
            <span class="badge cat-C">C</span> 5–9 ·
            <span class="badge cat-D">D</span> less than 5 · ties share a rank
        </div>
        <table>
            <thead><tr><th>Rank</th><th>Venue</th><th>Bookings</th><th>Category</th></tr></thead>
            <tbody>
            @foreach ($ranking as $row)
                <tr>
                    <td>{{ $row['rank'] }}</td>
                    <td>{{ $row['venue_name'] }}</td>
                    <td>
                        <div class="count">
                            <span>{{ $row['booking_count'] }}</span>
                            @if ($row['booking_count'] > 0)
                                <div class="bar" style="width: {{ $row['booking_count'] / $maxCount * 60 }}%"></div>
                            @endif
                        </div>
                    </td>
                    <td><span class="badge cat-{{ $row['category'] }}">{{ $row['category'] }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>

    {{-- API 2: highest / lowest booking counts --}}
    <div class="two">
        @foreach (['Most booked venues' => $highest, 'Least booked venues' => $lowest] as $title => $venues)
            <section class="card">
                <h2>{{ $title }}</h2>
                <table>
                    <tbody>
                    @foreach ($venues as $venue)
                        <tr>
                            <td>{{ $venue['name'] }} <span class="muted">· {{ $venue['city'] }}</span></td>
                            <td class="num">{{ $venue['booking_count'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach
    </div>

    {{-- Bookings on the selected day --}}
    <section class="card">
        <h2>Bookings on {{ CarbonImmutable::parse($date)->format('D, d M Y') }}</h2>
        @if ($bookings->isEmpty())
            <div class="empty">No bookings on this day.</div>
        @else
            <table>
                <thead><tr><th>Time</th><th>Venue</th><th>Court</th><th>Booked by</th></tr></thead>
                <tbody>
                @foreach ($bookings as $booking)
                    <tr>
                        <td>{{ Time::short($booking->start_time) }} – {{ Time::short($booking->end_time) }}</td>
                        <td>{{ $booking->court->venue->name }}</td>
                        <td>{{ $booking->court->name }}</td>
                        <td>{{ $booking->user->name }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>
</body>
</html>
