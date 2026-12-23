<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Lodgekit\Lodgekit;
use Lodgekit\LodgekitPlugin;
use Lodgekit\ModelMap;
use Lodgekit\Support\Currencies;
use Lodgekit\Support\TimeZones;
use UnitEnum;

/**
 * Creates the one property on first visit and edits it afterwards.
 *
 * @property-read Schema $form
 */
class PropertySettings extends Page
{
    private const int DEFAULT_CHECK_IN_HOUR = 14;

    private const int DEFAULT_CHECK_OUT_HOUR = 12;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    private ?bool $currencyLocked = null;

    #[Unexposed]
    public function mount(): void
    {
        $this->fillForm();
    }

    #[Exposed]
    public function save(): void
    {
        $data = $this->form->getState();

        try {
            if (Lodgekit::hasProperty()) {
                Lodgekit::updateProperty($data);
            } else {
                Lodgekit::createProperty($data);
            }
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(
                collect($exception->errors())
                    ->mapWithKeys(fn (array $messages, string $field): array => ['data.' . $field => $messages])
                    ->all()
            );
        }

        Notification::make()
            ->success()
            ->title(__('lodgekit::property.saved'))
            ->send();

        $this->fillForm();
    }

    #[Unexposed]
    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label(__('lodgekit::property.fields.name'))
                ->required()
                ->maxLength(255),
            TextInput::make('address')
                ->label(__('lodgekit::property.fields.address'))
                ->maxLength(255),
            Select::make('timezone')
                ->label(__('lodgekit::property.fields.timezone'))
                ->options(TimeZones::options())
                ->placeholder(__('lodgekit::property.placeholders.timezone'))
                ->helperText(__('lodgekit::property.helpers.timezone'))
                ->searchable()
                ->required(),
            Select::make('currency')
                ->label(__('lodgekit::property.fields.currency'))
                ->options(fn (): array => Currencies::options())
                ->searchable()
                ->required()
                ->disabled(fn (): bool => $this->isCurrencyLocked())
                ->helperText(fn (): ?string => $this->isCurrencyLocked()
                    ? __('lodgekit::property.currency_locked')
                    : null),
            Select::make('check_in_hour')
                ->label(__('lodgekit::property.fields.check_in_hour'))
                ->options($this->hourOptions())
                ->required(),
            Select::make('check_out_hour')
                ->label(__('lodgekit::property.fields.check_out_hour'))
                ->options($this->hourOptions())
                ->required(),
        ]);
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
        ]);
    }

    #[Unexposed]
    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make([
                    Action::make('save')
                        ->label(__('lodgekit::property.actions.save'))
                        ->submit('save')
                        ->keyBindings(['mod+s']),
                ])
                    ->alignment($this->getFormActionsAlignment())
                    ->sticky($this->areFormActionsSticky())
                    ->key('form-actions'),
            ]);
    }

    /**
     * Lodgekit defines no roles: when the host application has a policy for the
     * property model it decides, otherwise every panel user may edit it (ADR-0007).
     */
    public static function canAccess(): bool
    {
        $model = ModelMap::resolve('property');

        if (Gate::getPolicyFor($model) === null) {
            return true;
        }

        return Gate::allows('update', Lodgekit::findProperty() ?? $model);
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return LodgekitPlugin::get()->getNavigationGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('lodgekit::property.navigation_label');
    }

    public function getTitle(): string | Htmlable
    {
        return __('lodgekit::property.title');
    }

    /**
     * Evaluated once per request: the form closures ask for it several times per render.
     */
    private function isCurrencyLocked(): bool
    {
        return $this->currencyLocked ??= Lodgekit::findProperty()?->isCurrencyLocked() ?? false;
    }

    protected function fillForm(): void
    {
        $this->currencyLocked = null;

        $property = Lodgekit::findProperty();

        $this->form->fill($property?->only([
            'name',
            'address',
            'timezone',
            'currency',
            'check_in_hour',
            'check_out_hour',
        ]) ?? [
            // No time zone on purpose: app.timezone is usually UTC, which is almost never the property's own (ADR-0006)
            'check_in_hour' => self::DEFAULT_CHECK_IN_HOUR,
            'check_out_hour' => self::DEFAULT_CHECK_OUT_HOUR,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function hourOptions(): array
    {
        $options = [];

        foreach (range(0, 23) as $hour) {
            $options[$hour] = sprintf('%02d:00', $hour);
        }

        return $options;
    }
}
