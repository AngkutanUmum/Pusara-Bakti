<?php

namespace App\Filament\Pages\Auth;

use App\Support\NomorWa;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Auth\EditProfile;

class EditProfil extends EditProfile
{
    protected function getNoWaFormComponent(): Component
    {
        return TextInput::make('no_wa')
            ->label('Nomor WhatsApp')
            ->tel()
            ->maxLength(20)
            ->helperText('Contoh: 0812-3456-789')
            ->dehydrateStateUsing(fn (?string $state) => NomorWa::normalisasi($state))
            ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                if (filled($value) && NomorWa::normalisasi($value) === null) {
                    $fail('Nomor WhatsApp tidak valid.');
                }
            });
    }

    protected function getForms(): array
    {
        return [
            'form' => $this->form(
                $this->makeForm()
                    ->schema([
                        $this->getNameFormComponent(),
                        $this->getEmailFormComponent(),
                        $this->getNoWaFormComponent(),
                        $this->getPasswordFormComponent(),
                        $this->getPasswordConfirmationFormComponent(),
                    ])
                    ->operation('edit')
                    ->model($this->getUser())
                    ->statePath('data')
                    ->inlineLabel(! static::isSimple()),
            ),
        ];
    }
}
