@props(['name'])
{{-- Local decorative outlines. The adjacent navigation text supplies the accessible name. --}}
@php
  $paths = [
    'home' => 'M3 10 12 3l9 7M5 9v12h5v-7h4v7h5V9',
    'rooms' => 'M4 21h16M6 21V3h12v18M14 12h1',
    'book' => 'M5 5h14v16H5zM8 3v4m8-4v4M5 10h14m-7 3v5m-2.5-2.5h5',
    'bookings' => 'M8 5H5v16h14V5h-3M8 3h8v4H8zM8 12h8m-8 4h6',
    'today' => 'M5 5h14v16H5zM8 3v4m8-4v4M5 10h14m-11 5 2 2 5-4',
    'requests' => 'M4 4h16v16H4zM4 14h5l1 3h4l1-3h5M8 8h8m-8 3h5',
    'manage' => 'M4 21V3h12v6M2 21h10m0-9v9m-4-6h8m2-3 3 3-6 6h-3v-3z',
    'equipment' => 'm3 7 9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4m-9 4v10M7.5 5l9 4',
    'accounts' => 'M15 21v-2a5 5 0 0 0-10 0v2m12-7a4 4 0 0 1 4 4v3M14 6a4 4 0 1 1-8 0 4 4 0 0 1 8 0Zm3-3a4 4 0 0 1 0 8',
    'records' => 'M6 3h9l4 4v14H6zM14 3v5h5M9 12h7m-7 4h7m-7-8h2',
    'alert' => 'M12 3 2.5 20h19zM12 10v4m0 3h.01',
    'check' => 'm5 12.5 4.5 4.5L19 7.5',
    'clock' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM12 7v5l3 2',
    'menu' => 'M4 6h16M4 12h16M4 18h16',
    'close' => 'M6 6l12 12M18 6 6 18',
    'chevron' => 'm6 9 6 6 6-6',
    'arrow' => 'M5 12h14m-6-6 6 6-6 6',
    'departments' => 'M3 21h18M5 21V10l7-5 7 5v11M9 21v-5h6v5M9 12h.01M15 12h.01',
  ];
@endphp
<svg {{ $attributes }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="{{ $paths[$name] ?? $paths['rooms'] }}" /></svg>
