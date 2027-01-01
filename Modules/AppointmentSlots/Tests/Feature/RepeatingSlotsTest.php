<?php

namespace Modules\AppointmentSlots\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AppointmentSlots\Entities\AppointmentSlot;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RepeatingSlotsTest extends TestCase
{
    use RefreshDatabase;

    private const SLOT_LIMIT = 20;

    protected function setUp(): void
    {
        parent::setUp();

        // A wrong number of slots can repeat forever, so stop the test after a few.
        $created = 0;
        AppointmentSlot::creating(function () use (&$created) {
            if (++$created > self::SLOT_LIMIT) {
                throw new RuntimeException('The slots did not stop repeating.');
            }
        });
    }

    #[DataProvider('repeatingSlots')]
    public function test_a_slot_repeats_until_the_chosen_date($recurrence, $repeatTill, $expectedDates)
    {
        $this->signIn();

        $this->withoutExceptionHandling()->post(route('userappointmentslots.store'), [
            'start_time' => '2027-02-01 10:00:00',
            'end_time' => '2027-02-01 11:00:00',
            'recurrence' => $recurrence,
            'repeat_till' => $repeatTill,
            'user_id' => auth()->id(),
        ])->assertRedirect();

        $dates = AppointmentSlot::orderBy('id')->get()->map(function ($slot) {
            return $slot->start_time->format('Y-m-d H:i');
        });
        $this->assertSame($expectedDates, $dates->all());
    }

    public static function repeatingSlots()
    {
        return [
            'daily' => ['daily', '2027-02-04', ['2027-02-01 10:00', '2027-02-02 10:00', '2027-02-03 10:00', '2027-02-04 10:00']],
            'weekly' => ['weekly', '2027-02-17', ['2027-02-01 10:00', '2027-02-08 10:00', '2027-02-15 10:00']],
            'monthly' => ['monthly', '2027-04-05', ['2027-02-01 10:00', '2027-03-01 10:00', '2027-04-01 10:00']],
        ];
    }
}
