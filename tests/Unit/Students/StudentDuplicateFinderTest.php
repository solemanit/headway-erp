<?php

namespace Tests\Unit\Students;

use App\Models\Student;
use App\Services\Students\StudentDuplicateFinder;
use App\Services\Students\StudentMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentDuplicateFinderTest extends TestCase
{
    use RefreshDatabase;

    private StudentDuplicateFinder $finder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->finder = app(StudentDuplicateFinder::class);
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function phones(): array
    {
        return [
            'local mobile with dash' => ['01711-223344', ['01711223344', '8801711223344']],
            'local mobile with spaces' => ['01711 223 344', ['01711223344', '8801711223344']],
            'international with plus' => ['+880 1711-223344', ['8801711223344', '01711223344']],
            'international without plus' => ['8801711223344', ['8801711223344', '01711223344']],
            'land line' => ['(02) 9876-543', ['029876543']],
            'letters only' => ['call me', []],
            'empty' => ['', []],
        ];
    }

    /** @param  list<string>  $expected */
    #[DataProvider('phones')]
    public function test_phone_variants(string $phone, array $expected): void
    {
        $this->assertSame($expected, StudentDuplicateFinder::phoneVariants($phone));
    }

    public function test_names_and_emails_are_normalized(): void
    {
        $this->assertSame('rahim uddin', StudentDuplicateFinder::normalizeName("  RAHIM \t  uddin "));
        $this->assertSame('', StudentDuplicateFinder::normalizeName(null));
        $this->assertSame('rahim@example.com', StudentDuplicateFinder::normalizeEmail(' Rahim@Example.COM '));
        $this->assertNull(StudentDuplicateFinder::normalizeEmail('   '));
        $this->assertNull(StudentDuplicateFinder::normalizeEmail(null));
    }

    public function test_strong_matches_need_the_same_name_and_phone_in_any_format(): void
    {
        $match = Student::factory()->create(['name' => 'Rahim Uddin', 'phone' => '+880 1711-223344']);
        Student::factory()->create(['name' => 'Karim Uddin', 'phone' => '01711223344']);
        Student::factory()->create(['name' => 'Rahim Uddin', 'phone' => '01811223344']);
        Student::factory()->create(['name' => 'Rahim Uddin', 'phone' => '01711223344'])->delete();

        $matches = $this->finder->strongMatches('rahim  UDDIN', '01711 223344');

        $this->assertCount(1, $matches);
        $this->assertTrue($matches->first()->student->is($match));
        $this->assertSame([StudentMatch::ON_PHONE, StudentMatch::ON_NAME], $matches->first()->matchedOn);
        $this->assertTrue($matches->first()->isStrong());
    }

    public function test_strong_matches_can_exclude_a_student(): void
    {
        $student = Student::factory()->create(['name' => 'Rahim Uddin', 'phone' => '01711223344']);

        $this->assertCount(1, $this->finder->strongMatches('Rahim Uddin', '01711223344'));
        $this->assertCount(0, $this->finder->strongMatches('Rahim Uddin', '01711223344', $student->id));
        $this->assertCount(0, $this->finder->strongMatches('', '01711223344'));
        $this->assertCount(0, $this->finder->strongMatches('Rahim Uddin', 'no digits'));
    }

    public function test_find_reports_what_matched_with_strong_matches_first(): void
    {
        $emailOnly = Student::factory()->create([
            'name' => 'Someone Else', 'phone' => '01900000000', 'email' => 'RAHIM@example.com', 'registration_date' => '2026-11-01',
        ]);
        $phoneOnly = Student::factory()->create([
            'name' => 'Karim Uddin', 'phone' => '01711223344', 'email' => null, 'registration_date' => '2026-10-01',
        ]);
        $phoneAndEmail = Student::factory()->create([
            'name' => 'Karim Uddin', 'phone' => '8801711223344', 'email' => 'rahim@example.com', 'registration_date' => '2026-09-01',
        ]);
        $strong = Student::factory()->create([
            'name' => 'Rahim Uddin', 'phone' => '01711-223344', 'email' => null, 'registration_date' => '2026-01-01',
        ]);
        Student::factory()->create(['name' => 'Rahim Uddin', 'phone' => '01555555555', 'email' => null]);

        $matches = $this->finder->find('01711223344', 'Rahim@Example.com', 'Rahim Uddin');

        $this->assertSame(
            [$strong->id, $phoneAndEmail->id, $emailOnly->id, $phoneOnly->id],
            $matches->map(fn (StudentMatch $match): int => $match->student->id)->all(),
        );
        $this->assertSame([['phone', 'name'], ['phone', 'email'], ['email'], ['phone']], $matches->map->matchedOn->all());
        $this->assertSame([true, false, false, false], $matches->map->isStrong()->all());
    }

    public function test_find_needs_a_phone_or_an_email(): void
    {
        Student::factory()->create(['name' => 'Rahim Uddin']);

        $this->assertTrue($this->finder->find(null, null, 'Rahim Uddin')->isEmpty());
        $this->assertTrue($this->finder->find('', '  ', 'Rahim Uddin')->isEmpty());
    }

    public function test_find_returns_at_most_ten_matches(): void
    {
        Student::factory()->count(12)->create(['phone' => '01711223344']);

        $this->assertCount(StudentDuplicateFinder::MAX_MATCHES, $this->finder->find('01711223344', null, null));
    }
}
