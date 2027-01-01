<?php

namespace Modules\Client\Tests\Unit;

use Carbon\Carbon;
use Modules\Client\Entities\Client;
use Tests\TestCase;

class ClientWorkingDaysTest extends TestCase
{
    public function test_working_days_count_the_weekdays_of_the_month()
    {
        $workingDays = (new Client())->getWorkingDays(Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31'));

        $this->assertSame(21, $workingDays);
    }
}
