<?php

namespace App\Domain\OpenFoodFacts;

enum ReloadResult: string
{
    case Updated = 'updated';
    case NotFound = 'not_found';
    case Unavailable = 'unavailable';
}
