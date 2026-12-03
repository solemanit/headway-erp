<?php

namespace Tests\Feature\Api\V1\Academic;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Promotion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromotionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00'));
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'code' => ' victory26 ',
            'name' => 'Victory Day Offer',
            'description' => 'For admissions in December.',
            'discount_type' => 'percentage',
            'discount_value' => '15',
            'course_id' => null,
            'starts_at' => '2026-12-01',
            'ends_at' => '2026-12-31',
            'max_uses' => 100,
            'is_active' => true,
        ], $overrides);
    }

    public function test_guests_and_users_without_permission_are_rejected(): void
    {
        $this->assertApiError($this->getJson('/api/v1/promotions'), 401);
        $this->assertApiError($this->getJson('/api/v1/promotions/validate?code=X&course_id=1'), 401);

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson('/api/v1/promotions'), 403);
        $this->assertApiError($this->postJson('/api/v1/promotions', $this->payload()), 403);
    }

    public function test_index_lists_promotions_with_filters(): void
    {
        $this->actingAsRole('Admission Officer');
        $course = Course::factory()->create(['code' => 'WEB-101']);
        Promotion::factory()->percentage('10.00')->create(['code' => 'WINTER10', 'name' => 'Winter Offer', 'starts_at' => '2026-12-01', 'ends_at' => '2027-01-31', 'max_uses' => 50, 'used_count' => 5]);
        Promotion::factory()->fixed('2000.00')->forCourse($course)->create(['code' => 'WEB2000', 'name' => 'Web Fixed', 'starts_at' => null, 'ends_at' => null, 'max_uses' => null]);
        Promotion::factory()->inactive()->create(['code' => 'OFF1', 'name' => 'Paused']);
        Promotion::factory()->create(['code' => 'OLD1', 'name' => 'Old', 'starts_at' => '2026-10-01', 'ends_at' => '2026-11-30']);
        Promotion::factory()->create(['code' => 'FULL1', 'name' => 'Full', 'starts_at' => null, 'ends_at' => null, 'max_uses' => 3, 'used_count' => 3]);
        Promotion::factory()->create(['code' => 'NEXT1', 'name' => 'Next', 'starts_at' => '2027-01-01', 'ends_at' => '2027-01-31']);

        $response = $this->getJson('/api/v1/promotions?sort=code');
        $this->assertApiSuccess($response)->assertJsonPath('meta.total', 6);
        $byCode = collect($response->json('data'))->keyBy('code');

        $this->assertSame('active', $byCode['WINTER10']['status']);
        $this->assertSame('10.00', $byCode['WINTER10']['discount_value']);
        $this->assertSame(45, $byCode['WINTER10']['remaining_uses']);
        $this->assertTrue($byCode['WINTER10']['applies_to_all_courses']);
        $this->assertSame('2026-12-01', $byCode['WINTER10']['starts_at']);
        $this->assertSame(['id' => $course->id, 'code' => 'WEB-101', 'name' => $course->name], $byCode['WEB2000']['course']);
        $this->assertSame('2000.00', $byCode['WEB2000']['discount_value']);
        $this->assertNull($byCode['WEB2000']['remaining_uses']);
        $this->assertSame('inactive', $byCode['OFF1']['status']);
        $this->assertSame('expired', $byCode['OLD1']['status']);
        $this->assertSame('exhausted', $byCode['FULL1']['status']);
        $this->assertSame('scheduled', $byCode['NEXT1']['status']);
        $this->assertSame(['edit' => false, 'delete' => false], $byCode['WINTER10']['can']);

        $codes = fn (string $query): array => array_column($this->getJson('/api/v1/promotions?sort=code&'.$query)->assertOk()->json('data'), 'code');

        $this->assertSame(['OFF1'], $codes('filter[is_active]=0'));
        $this->assertSame(['WEB2000'], $codes("filter[course_id]={$course->id}"));
        $this->assertSame(['WEB2000', 'WINTER10'], $codes('filter[valid_on]=2026-12-15'));
        $this->assertSame(['NEXT1', 'WEB2000', 'WINTER10'], $codes('filter[valid_on]=2027-01-15'));
        $this->assertSame(['WINTER10'], $codes('search=winter'));
        $this->assertSame(['FULL1'], $codes('search=full1'));

        $this->assertApiError($this->getJson('/api/v1/promotions?filter[valid_on]=15-12-2026'), 422)->assertJsonValidationErrors('filter.valid_on');
        $this->assertApiError($this->getJson('/api/v1/promotions?sort=description'), 400);
    }

    public function test_promotion_can_be_created(): void
    {
        $this->actingAsRole('Manager');

        $response = $this->postJson('/api/v1/promotions', $this->payload());

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', 'Promotion created successfully.')
            ->assertJsonPath('data.code', 'VICTORY26')
            ->assertJsonPath('data.discount_type', 'percentage')
            ->assertJsonPath('data.discount_type_label', 'Percentage')
            ->assertJsonPath('data.discount_value', '15.00')
            ->assertJsonPath('data.course', null)
            ->assertJsonPath('data.applies_to_all_courses', true)
            ->assertJsonPath('data.used_count', 0)
            ->assertJsonPath('data.remaining_uses', 100)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.can', ['edit' => true, 'delete' => false]);

        $promotion = Promotion::where('code', 'VICTORY26')->sole();
        $this->assertSame('15.00', $promotion->discount_value);
        $this->assertNotNull($promotion->created_by);
        $this->assertSame(1, AuditLog::where('event', 'created')->where('auditable_type', $promotion->getMorphClass())->count());
    }

    public function test_fixed_promotion_for_a_course(): void
    {
        $this->actingAsRole('Administrator');
        $course = Course::factory()->create();

        $this->postJson('/api/v1/promotions', $this->payload([
            'code' => 'web-2000',
            'discount_type' => 'fixed',
            'discount_value' => '2000.5',
            'course_id' => $course->id,
            'starts_at' => null,
            'ends_at' => null,
            'max_uses' => null,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.code', 'WEB-2000')
            ->assertJsonPath('data.discount_value', '2000.50')
            ->assertJsonPath('data.course.id', $course->id)
            ->assertJsonPath('data.applies_to_all_courses', false)
            ->assertJsonPath('data.max_uses', null);
    }

    public function test_store_validation(): void
    {
        $this->actingAsRole('Administrator');
        Promotion::factory()->create(['code' => 'TAKEN']);
        Promotion::factory()->create(['code' => 'DELETED'])->delete();
        $notEligible = Course::factory()->notDiscountEligible()->create();
        $deletedCourse = Course::factory()->create();
        $deletedCourse->delete();

        $this->assertApiError($this->postJson('/api/v1/promotions', [
            'code' => 'bad code',
            'name' => '',
            'discount_type' => 'none',
            'discount_value' => '0',
            'starts_at' => '2026-12-31',
            'ends_at' => '2026-12-01',
            'max_uses' => 0,
            'is_active' => 'perhaps',
        ]), 422)->assertJsonValidationErrors(['code', 'name', 'discount_type', 'discount_value', 'ends_at', 'max_uses', 'is_active']);

        $response = $this->postJson('/api/v1/promotions', $this->payload(['discount_value' => '100.01']));
        $this->assertApiError($response, 422)->assertJsonValidationErrors('discount_value');
        $this->assertSame('A percentage discount cannot exceed 100%.', $response->json('errors.discount_value.0'));

        $this->postJson('/api/v1/promotions', $this->payload(['code' => 'HUNDRED', 'discount_value' => '100']))->assertCreated();

        $response = $this->postJson('/api/v1/promotions', $this->payload(['discount_type' => 'fixed', 'discount_value' => '-5']));
        $this->assertApiError($response, 422)->assertJsonValidationErrors('discount_value');
        $this->assertSame('The discount value must be greater than 0.', $response->json('errors.discount_value.0'));

        $this->assertApiError($this->postJson('/api/v1/promotions', $this->payload(['code' => 'taken'])), 422)->assertJsonValidationErrors('code');
        $this->assertApiError($this->postJson('/api/v1/promotions', $this->payload(['code' => 'DELETED'])), 422)->assertJsonValidationErrors('code');

        $response = $this->postJson('/api/v1/promotions', $this->payload(['code' => 'NEW1', 'course_id' => $notEligible->id]));
        $this->assertApiError($response, 422)->assertJsonValidationErrors('course_id');
        $this->assertSame('The selected course is not eligible for discounts.', $response->json('errors.course_id.0'));
        $this->assertApiError($this->postJson('/api/v1/promotions', $this->payload(['code' => 'NEW2', 'course_id' => $deletedCourse->id])), 422)
            ->assertJsonValidationErrors('course_id');
    }

    public function test_show_and_update(): void
    {
        $this->actingAsRole('Manager');
        $promotion = Promotion::factory()->percentage('10.00')->create(['code' => 'EID10', 'used_count' => 4, 'max_uses' => 10]);

        $this->assertApiSuccess($this->getJson("/api/v1/promotions/{$promotion->id}"))
            ->assertJsonPath('data.code', 'EID10')
            ->assertJsonPath('data.used_count', 4);

        $this->assertApiSuccess($this->putJson("/api/v1/promotions/{$promotion->id}", $this->payload([
            'code' => 'eid10',
            'discount_value' => '12.5',
            'max_uses' => 4,
            'is_active' => false,
        ])))
            ->assertJsonPath('message', 'Promotion updated successfully.')
            ->assertJsonPath('data.code', 'EID10')
            ->assertJsonPath('data.discount_value', '12.50')
            ->assertJsonPath('data.max_uses', 4)
            ->assertJsonPath('data.status', 'inactive');

        $response = $this->putJson("/api/v1/promotions/{$promotion->id}", $this->payload(['code' => 'EID10', 'max_uses' => 3]));
        $this->assertApiError($response, 422)->assertJsonValidationErrors('max_uses');
        $this->assertSame('The maximum uses cannot be lower than the 4 times this promotion has already been used.', $response->json('errors.max_uses.0'));

        $audit = AuditLog::where('event', 'updated')->where('auditable_type', $promotion->getMorphClass())->where('auditable_id', $promotion->id)->sole();
        $this->assertSame('10.00', $audit->old_values['discount_value']);
    }

    public function test_update_keeps_an_unchanged_course_that_is_no_longer_eligible(): void
    {
        $this->actingAsRole('Administrator');
        $course = Course::factory()->create();
        $promotion = Promotion::factory()->forCourse($course)->create(['code' => 'KEEP1']);
        $course->update(['is_discount_eligible' => false]);

        $this->putJson("/api/v1/promotions/{$promotion->id}", $this->payload(['code' => 'KEEP1', 'course_id' => $course->id]))->assertOk();
    }

    public function test_update_requires_promotions_edit(): void
    {
        $this->actingAsRole('Course Coordinator');
        $promotion = Promotion::factory()->create();

        $this->getJson("/api/v1/promotions/{$promotion->id}")->assertOk();
        $this->assertApiError($this->putJson("/api/v1/promotions/{$promotion->id}", $this->payload()), 403);
    }

    public function test_unused_promotion_is_soft_deleted(): void
    {
        $this->actingAsRole('Administrator');
        $promotion = Promotion::factory()->create();

        $this->assertApiSuccess($this->deleteJson("/api/v1/promotions/{$promotion->id}"))->assertJsonPath('message', 'Promotion deleted.');

        $this->assertSoftDeleted($promotion);
        $this->assertApiError($this->getJson("/api/v1/promotions/{$promotion->id}"), 404);
    }

    public function test_used_promotion_cannot_be_deleted(): void
    {
        $this->actingAsRole('Administrator');
        $used = Promotion::factory()->create(['used_count' => 1]);
        $referenced = Promotion::factory()->create(['used_count' => 0]);
        Enrollment::factory()->create(['promotion_id' => $referenced->id]);

        $this->assertApiError($this->deleteJson("/api/v1/promotions/{$used->id}"), 409)
            ->assertJsonPath('code', 'promotion_in_use')
            ->assertJsonPath('message', 'This promotion has already been used and cannot be deleted. Deactivate it instead.');
        $this->assertApiError($this->deleteJson("/api/v1/promotions/{$referenced->id}"), 409);

        $this->assertNotSoftDeleted($used);
        $this->assertNotSoftDeleted($referenced);
    }

    public function test_delete_requires_promotions_delete(): void
    {
        $this->actingAsRole('Manager');
        $promotion = Promotion::factory()->create();

        $this->assertApiError($this->deleteJson("/api/v1/promotions/{$promotion->id}"), 403);
    }

    // ------------------------------------------------------------------ validate

    public function test_validate_returns_the_discount_for_the_course_fee(): void
    {
        $this->actingAsUserWithPermissions(['enrollments.create']);
        $course = Course::factory()->active()->create(['regular_fee' => '25000.00']);
        Promotion::factory()->percentage('12.50')->create(['code' => 'EARLY125']);

        $this->assertApiSuccess($this->getJson("/api/v1/promotions/validate?code= early125 &course_id={$course->id}"))
            ->assertJsonPath('message', 'The promotion code is valid.')
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.reason', null)
            ->assertJsonPath('data.reason_code', null)
            ->assertJsonPath('data.promotion.code', 'EARLY125')
            ->assertJsonPath('data.regular_fee', '25000.00')
            ->assertJsonPath('data.discount_amount', '3125.00')
            ->assertJsonPath('data.final_fee', '21875.00');
    }

    public function test_validate_caps_a_fixed_discount_at_the_fee(): void
    {
        $this->actingAsRole('Admission Officer');
        $course = Course::factory()->create(['regular_fee' => '4000.00']);
        Promotion::factory()->fixed('5000.00')->forCourse($course)->create(['code' => 'BIG']);

        $this->getJson("/api/v1/promotions/validate?code=BIG&course_id={$course->id}")
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.discount_amount', '4000.00')
            ->assertJsonPath('data.final_fee', '0.00');
    }

    public function test_validate_explains_why_a_code_cannot_be_used(): void
    {
        $this->actingAsRole('Admission Officer');
        $course = Course::factory()->create(['code' => 'WEB-101']);
        $ineligible = Course::factory()->notDiscountEligible()->create(['code' => 'OFC-1']);
        Promotion::factory()->expired()->create(['code' => 'OLD', 'ends_at' => '2026-11-30']);
        Promotion::factory()->forCourse(Course::factory()->create(['code' => 'GD-201']))->create(['code' => 'GDONLY']);
        Promotion::factory()->create(['code' => 'ANY']);

        $check = fn (string $code, Course $target) => $this->getJson("/api/v1/promotions/validate?code={$code}&course_id={$target->id}")->assertOk();

        $check('NOPE', $course)
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.reason_code', 'promotion_unknown')
            ->assertJsonPath('data.reason', 'The promotion code "NOPE" does not exist.')
            ->assertJsonPath('message', 'The promotion code "NOPE" does not exist.')
            ->assertJsonPath('data.promotion', null)
            ->assertJsonPath('data.discount_amount', null)
            ->assertJsonPath('data.final_fee', null);
        $check('OLD', $course)->assertJsonPath('data.reason_code', 'promotion_expired')
            ->assertJsonPath('data.reason', 'The promotion code OLD expired on 30 Nov 2026.');
        $check('GDONLY', $course)->assertJsonPath('data.reason_code', 'promotion_not_applicable')
            ->assertJsonPath('data.reason', 'The promotion code GDONLY does not apply to WEB-101.');
        $check('ANY', $ineligible)->assertJsonPath('data.reason_code', 'course_not_discount_eligible');
    }

    public function test_validate_on_a_given_date(): void
    {
        $this->actingAsRole('Admission Officer');
        $course = Course::factory()->create();
        Promotion::factory()->create(['code' => 'JAN', 'starts_at' => '2027-01-01', 'ends_at' => '2027-01-31']);

        $this->getJson("/api/v1/promotions/validate?code=JAN&course_id={$course->id}")
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.reason_code', 'promotion_not_started');
        $this->getJson("/api/v1/promotions/validate?code=JAN&course_id={$course->id}&date=2027-01-10")
            ->assertJsonPath('data.valid', true);
    }

    public function test_validate_input_and_permission(): void
    {
        $this->actingAsRole('Admission Officer');
        $deleted = Course::factory()->create();
        $deleted->delete();

        $this->assertApiError($this->getJson('/api/v1/promotions/validate'), 422)->assertJsonValidationErrors(['code', 'course_id']);
        $this->assertApiError($this->getJson("/api/v1/promotions/validate?code=X&course_id={$deleted->id}&date=tomorrow"), 422)
            ->assertJsonValidationErrors(['course_id', 'date']);

        $this->actingAsRole('Accountant');
        $course = Course::factory()->create();
        $this->assertApiError($this->getJson("/api/v1/promotions/validate?code=X&course_id={$course->id}"), 403);
    }
}
