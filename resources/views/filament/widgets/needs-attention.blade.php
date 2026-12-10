@php
    $items = $this->items();
    $next = $this->nextStep();
    $colors = ['danger' => '#dc2626', 'warning' => '#d97706', 'info' => '#0284c7'];
@endphp
<x-filament-widgets::widget>
    <x-filament::section heading="What needs doing" icon="heroicon-o-clipboard-document-check">
        @if (count($items) === 0)
            <p class="dam-attention-empty">Nothing urgent. {{ $next['text'] }}
                <x-filament::link :href="$next['url']">{{ $next['action'] }}</x-filament::link>
            </p>
        @else
            <ul class="dam-attention">
                @foreach ($items as $item)
                    <li style="--dam-level: {{ $colors[$item['level']] }}">
                        <div>
                            <strong>{{ $item['title'] }}</strong>
                            <span>{{ $item['text'] }}</span>
                        </div>
                        @if ($item['url'])
                            <x-filament::button :href="$item['url']" tag="a" size="sm" color="gray">{{ $item['action'] }}</x-filament::button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
