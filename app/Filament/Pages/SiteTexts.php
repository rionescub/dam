<?php

namespace App\Filament\Pages;

use App\Repositories\TeamSettingsRepository;
use App\Settings\SiteSections;
use App\Settings\SiteSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * The texts, pictures and files of the site's pages, for the country in the
 * URL: one menu item per page of the site, as in Nova's settings. Saved where
 * Nova saved them (nova_settings, per team), so both admins show the same.
 */
class SiteTexts extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Site pages';

    protected static ?string $slug = 'site-texts';

    protected static ?int $navigationSort = 10;

    #[Url]
    public string $section = 'homepage';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        abort_unless(isset(SiteSettings::PAGES[$this->section]), 404);

        $repository = $this->repository();
        $this->form->fill(collect(SiteSettings::fields($this->section))
            ->mapWithKeys(fn (array $f) => [$f['key'] => $repository->getSetting($f['key'])])
            ->all());
    }

    protected function repository(): TeamSettingsRepository
    {
        return new TeamSettingsRepository(auth()->user()->current_team_id, $this->section);
    }

    public static function getNavigationItems(): array
    {
        $group = static::getNavigationGroup();

        return collect(SiteSettings::PAGES)->values()->map(function (string $label, int $i) use ($group) {
            $section = array_keys(SiteSettings::PAGES)[$i];

            return NavigationItem::make($label)
                ->group($group)
                ->icon(match ($section) {
                    'homepage' => Heroicon::OutlinedHome,
                    'emails' => Heroicon::OutlinedEnvelopeOpen,
                    'translations' => Heroicon::OutlinedLanguage,
                    default => Heroicon::OutlinedDocumentText,
                })
                ->sort(10 + $i)
                ->url(fn () => static::getUrl(['section' => $section]))
                ->isActiveWhen(fn () => request()->routeIs(static::getRouteName())
                    && request()->query('section', 'homepage') === $section);
        })->all();
    }

    public function getTitle(): string|Htmlable
    {
        return SiteSettings::PAGES[$this->section] ?? 'Site texts';
    }

    public function getSubheading(): ?string
    {
        return $this->section === 'emails'
            ? 'Leave an email empty to send the built-in text.'
            : 'What the site shows on this page for '.(auth()->user()->currentTeam?->name ?? 'this country').'. Changes show on the site as soon as you save.';
    }

    public function form(Schema $schema): Schema
    {
        $sections = SiteSections::for($this->section);
        // A long page (menus and messages) opens with its parts closed
        $long = count($sections) > 6;
        $components = [];

        if (count($sections) > 2) {
            $components[] = $this->jumpBar($sections);
        }

        foreach ($sections as $i => $part) {
            $components[] = Section::make($part['title'])
                ->id("part-{$i}")
                ->description($part['where'])
                ->icon($part['icon'])
                ->afterHeader([
                    Text::make($part['tag'])->badge()->color('primary'),
                    Text::make(trans_choice('{1} 1 text|[2,*] :count texts', count($part['fields']), ['count' => count($part['fields'])]))->badge()->color('gray'),
                ])
                ->collapsible()
                ->collapsed($long && $i > 0)
                ->columns(2)
                ->schema(array_map(fn (array $f) => $this->field($f), $part['fields']));
        }

        return $schema->statePath('data')->components($components);
    }

    /** Links to each part of the page, named by their tag and title. */
    protected function jumpBar(array $sections): Html
    {
        $links = collect($sections)->map(fn (array $part, int $i) => sprintf(
            // A closed part opens when its link is followed
            '<a href="#part-%1$d" x-on:click.prevent="$dispatch(\'expand-section\', { id: \'part-%1$d\' }); $nextTick(() => document.getElementById(\'part-%1$d\').scrollIntoView({ behavior: \'smooth\' }))" class="site-texts-jump"><span class="site-texts-jump-tag">%2$s</span>%3$s</a>',
            $i,
            e($part['tag']),
            e($part['title']),
        ))->implode('');

        return Html::make(new HtmlString('<nav x-data class="site-texts-jumps" aria-label="Parts of this page">'.$links.'</nav>'));
    }

    protected function field(array $f): Field
    {
        $field = match ($f['type']) {
            'textarea' => Textarea::make($f['key'])->rows(4)->columnSpanFull(),
            'trix' => RichEditor::make($f['key'])->columnSpanFull(),
            'image' => FileUpload::make($f['key'])->image()->disk('public')->visibility('public')->maxSize(8192)->imagePreviewHeight('120'),
            'file' => FileUpload::make($f['key'])->disk('public')->visibility('public')->acceptedFileTypes(['application/pdf'])->maxSize(16384)
                ->helperText('PDF, up to 16 MB.'),
            'url' => TextInput::make($f['key'])->url()->maxLength(2048),
            'date' => DatePicker::make($f['key'])->native(false),
            'number' => TextInput::make($f['key'])->numeric(),
            default => TextInput::make($f['key'])->maxLength(65535),
        };

        return $field->label(trim($f['label']));
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $repository = $this->repository();

        foreach (SiteSettings::fields($this->section) as $f) {
            $value = $state[$f['key']] ?? null;
            $old = $repository->getSetting($f['key']);

            if ($value !== $old) {
                $repository->setSetting($f['key'], $value);
            }

            // A replaced or removed picture / PDF is deleted, as Nova did, unless
            // something else still shows it (another country, page or record)
            if (in_array($f['type'], ['image', 'file'], true) && $old && $old !== $value && ! $this->fileInUse($old)) {
                Storage::disk('public')->delete($old);
            }
        }

        Notification::make()->title('Saved. The site shows the new texts now.')->success()->send();
    }

    /** Whether a stored file is still named by a setting of any country or by a record. */
    protected function fileInUse(string $path): bool
    {
        $columns = [
            'nova_settings' => ['value'], 'sponsors' => ['image'], 'galleries' => ['image'],
            'blogs' => ['image'], 'works' => ['file_path', 'thumbnail_path'],
        ];

        foreach ($columns as $table => $names) {
            foreach ($names as $column) {
                if (DB::table($table)->where($column, $path)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getFormContentComponent()]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make([
                    Action::make('save')->label('Save')->submit('save')->keyBindings(['mod+s']),
                ])->sticky()->key('form-actions'),
            ]);
    }
}
