<x-mail::message>
# {{ $heading }}

Hi {{ $name }},

{{ $intro }}

@foreach ($lines as $line)
- {{ $line }}
@endforeach

@foreach ($buttons as $button)
<x-mail::button :url="$button['url']" :color="$button['color']">
{{ $button['label'] }}
</x-mail::button>
@endforeach

{{ $outro }}

Thanks,<br>
ReserveBot
</x-mail::message>
