@props(['value'])

<time datetime="{{ $value->toIso8601String() }}" title="{{ $value->utc()->format('j M Y, H:i') }} UTC" {{ $attributes }}>{{ $value->diffForHumans() }}</time>
