<?php

namespace Tests\Feature\Common;

use Illuminate\Support\Facades\DB;
use Tests\Feature\FeatureTestCase;

class IndexNameLengthTest extends FeatureTestCase
{
    /** MySQL allows 64 characters and the web installer adds a four-character table prefix. */
    public function testIndexNamesFitMysqlWithTheInstallersPrefix(): void
    {
        $names = collect(DB::select("select name from sqlite_master where type = 'index' and name not like 'sqlite_%'"))->pluck('name');
        $prefix = DB::getTablePrefix();

        $this->assertNotEmpty($names);
        $this->assertSame([], $names->filter(fn ($name) => strlen($name) - strlen($prefix) > 60)->values()->all());
    }
}
