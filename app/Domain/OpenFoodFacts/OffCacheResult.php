<?php

namespace App\Domain\OpenFoodFacts;

/**
 * Outcome of applying an Open Food Facts document to a cached product.
 */
enum OffCacheResult
{
    /** Written, but no field Comelo uses changed. */
    case Unchanged;
    /** A field Comelo uses changed. */
    case Updated;
    /** The row was "not found" and now has data. */
    case Found;
    /** The document is not newer than the data: nothing written. */
    case Older;
}
