<?php

namespace App\Filament\Pages\Auth;

use Filament\Forms\Components\Component;
use Filament\Pages\Auth\Login;

/** Masuk panel pengurus: sama dengan bawaan Filament, tanpa tabindex positif (urutan fokus mengikuti urutan layar). */
class Masuk extends Login
{
    protected static bool $isDiscovered = false;

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->extraInputAttributes([]);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->extraInputAttributes([]);
    }
}
