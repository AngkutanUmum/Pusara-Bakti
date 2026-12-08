<?php

namespace App\Enums;

enum StatusPerbaikan: string
{
    case Direncanakan = 'direncanakan';
    case Dikerjakan = 'dikerjakan';
    case Selesai = 'selesai';
}
