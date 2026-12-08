<?php

namespace AdminPhp\Tests\Fixtures;

use AdminPhp\Concerns\HasPublication;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Publishable without revisions: saving a published event changes the site at once.
 */
class Event extends Model
{
    use HasPublication;
    use HasUlids;
}
