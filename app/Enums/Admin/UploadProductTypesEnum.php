<?php

declare(strict_types=1);

namespace App\Enums\Admin;

enum UploadProductTypesEnum: string
{
    case Model = 'model';
    case Chain = 'chain';
}
