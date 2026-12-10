<x-filament-widgets::widget>
    <div class="dam-welcome" style="background-image: url('{{ asset('images/admin/danube-strip.jpg') }}')">
        <div class="dam-welcome__text">
            <p class="dam-welcome__country">{{ \Filament\Facades\Filament::getTenant()?->name }}</p>
            <h2>{{ $this->greeting() }}</h2>
            <p>Everything for the contest and the site is in the menu on the left. Start with what needs doing below.</p>
        </div>
        <nav class="dam-welcome__links" aria-label="Quick links">
            @foreach ($this->links() as $link)
                <a href="{{ $link['url'] }}" @if ($link['external'] ?? false) target="_blank" rel="noopener" @endif>
                    <x-filament::icon :icon="$link['icon']" class="dam-welcome__icon" />
                    {{ $link['label'] }}
                </a>
            @endforeach
        </nav>
    </div>
</x-filament-widgets::widget>
