<?php

namespace App\Import;

final class InventarisHasil
{
    public function __construct(public int $dibuat = 0, public int $dilewati = 0, public int $isu = 0) {}
}
