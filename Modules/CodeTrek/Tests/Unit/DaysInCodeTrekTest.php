<?php

namespace Modules\CodeTrek\Tests\Unit;

use Modules\CodeTrek\Entities\CodeTrekApplicant;
use Tests\TestCase;

class DaysInCodeTrekTest extends TestCase
{
    public function test_active_applicants_show_the_full_days_since_they_started()
    {
        $this->travelTo('2027-01-15 05:00:00');

        $applicant = new CodeTrekApplicant(['status' => 'active', 'start_date' => '2026-12-01']);

        $this->assertSame(45, $applicant->days_in_codetrek);
    }

    public function test_completed_applicants_show_the_days_until_their_internship()
    {
        $applicant = new CodeTrekApplicant([
            'status' => 'completed',
            'start_date' => '2026-11-01',
            'internship_start_date' => '2026-12-15',
        ]);

        $this->assertSame(44, $applicant->days_in_codetrek);
    }
}
