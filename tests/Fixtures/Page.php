<?php

namespace BlackpigCreatif\Atelier\Tests\Fixtures;

use BlackpigCreatif\Atelier\Concerns\HasAtelierBlocks;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    use HasAtelierBlocks;

    protected $guarded = [];
}
