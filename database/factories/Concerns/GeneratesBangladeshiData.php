<?php

namespace Database\Factories\Concerns;

use App\Enums\Gender;
use Illuminate\Support\Str;
use OverflowException;

/**
 * Realistic Bangladeshi people, phone numbers and addresses for factories.
 * Emails always use reserved example domains so seeded data can never mail a
 * real person.
 */
trait GeneratesBangladeshiData
{
    /** @var list<string> */
    protected const array BD_MALE_FIRST_NAMES = [
        'Abdur', 'Arif', 'Asif', 'Fahim', 'Habibur', 'Imran', 'Jubayer', 'Kamrul', 'Mahmudul', 'Mehedi',
        'Mizanur', 'Nayeem', 'Rafiq', 'Rakib', 'Rashed', 'Sabbir', 'Sakib', 'Shakil', 'Shahriar', 'Tanvir',
        'Tariqul', 'Towhid', 'Zahid', 'Ziaur', 'Anisur', 'Mamun', 'Nazmul', 'Riyad', 'Saiful', 'Touhid',
    ];

    /** @var list<string> */
    protected const array BD_FEMALE_FIRST_NAMES = [
        'Afroza', 'Ayesha', 'Farhana', 'Fatema', 'Jannatul', 'Lamia', 'Mim', 'Nadia', 'Nasrin', 'Nusrat',
        'Rifat', 'Riya', 'Sadia', 'Shamima', 'Sharmin', 'Sumaiya', 'Tahmina', 'Tasnim', 'Umme', 'Israt',
        'Mahfuza', 'Ruma', 'Shirin', 'Tania', 'Moushumi', 'Fariha', 'Anika', 'Maliha', 'Raisa', 'Sanjida',
    ];

    /** @var list<string> */
    protected const array BD_SURNAMES = [
        'Rahman', 'Hossain', 'Islam', 'Ahmed', 'Chowdhury', 'Khan', 'Uddin', 'Sarker', 'Talukder', 'Mia',
        'Siddique', 'Haque', 'Alam', 'Karim', 'Bhuiyan', 'Mollah', 'Kabir', 'Mahmud', 'Sheikh', 'Biswas',
    ];

    /** @var list<string> */
    protected const array BD_FEMALE_SURNAMES = ['Akter', 'Begum', 'Khatun', 'Sultana', 'Jahan', 'Parvin'];

    /** @var list<array{0: string, 1: string, 2: string}> area, city, post code */
    protected const array BD_URBAN_AREAS = [
        ['Dhanmondi', 'Dhaka', '1209'], ['Mirpur 10', 'Dhaka', '1216'], ['Uttara Sector 7', 'Dhaka', '1230'],
        ['Mohammadpur', 'Dhaka', '1207'], ['Banani', 'Dhaka', '1213'], ['Badda', 'Dhaka', '1212'],
        ['Farmgate', 'Dhaka', '1215'], ['Motijheel', 'Dhaka', '1000'], ['Bashundhara R/A', 'Dhaka', '1229'],
        ['Shyamoli', 'Dhaka', '1207'], ['Agrabad', 'Chattogram', '4100'], ['Panchlaish', 'Chattogram', '4203'],
        ['Khulshi', 'Chattogram', '4225'], ['Halishahar', 'Chattogram', '4216'], ['Nasirabad', 'Chattogram', '4210'],
        ['GEC Circle', 'Chattogram', '4000'],
    ];

    /** @var list<array{0: string, 1: string}> upazila, district */
    protected const array BD_HOME_DISTRICTS = [
        ['Debidwar', 'Cumilla'], ['Begumganj', 'Noakhali'], ['Bakerganj', 'Barishal'], ['Paba', 'Rajshahi'],
        ['Beanibazar', 'Sylhet'], ['Trishal', 'Mymensingh'], ['Mithapukur', 'Rangpur'], ['Sherpur', 'Bogura'],
        ['Jhikargacha', 'Jashore'], ['Bhanga', 'Faridpur'], ['Mirzapur', 'Tangail'], ['Chhagalnaiya', 'Feni'],
        ['Hajiganj', 'Chandpur'], ['Bhairab', 'Kishoreganj'], ['Patiya', 'Chattogram'], ['Savar', 'Dhaka'],
    ];

    /** @var list<string> */
    protected const array BD_BANKS = [
        'Dutch-Bangla Bank', 'BRAC Bank', 'Islami Bank Bangladesh', 'Eastern Bank', 'The City Bank',
        'Sonali Bank', 'Prime Bank', 'Mutual Trust Bank', 'United Commercial Bank', 'Standard Chartered Bangladesh',
    ];

    protected function bdGender(): Gender
    {
        return fake()->randomElement([Gender::Male, Gender::Female]);
    }

    protected function bdName(?Gender $gender = null): string
    {
        return ($gender ?? $this->bdGender()) === Gender::Female ? $this->bdFemaleName() : $this->bdMaleName();
    }

    protected function bdMaleName(?string $surname = null): string
    {
        return fake()->randomElement(self::BD_MALE_FIRST_NAMES).' '.($surname ?? fake()->randomElement(self::BD_SURNAMES));
    }

    protected function bdFemaleName(): string
    {
        return fake()->randomElement(self::BD_FEMALE_FIRST_NAMES).' '
            .fake()->randomElement([...self::BD_FEMALE_SURNAMES, ...self::BD_SURNAMES]);
    }

    /** Mobile number in the 01[3-9]XXXXXXXX format. */
    protected function bdPhone(): string
    {
        return '01'.fake()->numberBetween(3, 9).fake()->numerify('########');
    }

    /** Name-based address on a reserved example domain (never deliverable). */
    protected function bdEmail(string $name): string
    {
        return Str::slug($name, '.').fake()->unique()->numberBetween(10, 99999).'@'
            .fake()->randomElement(['example.com', 'example.net', 'example.org']);
    }

    protected function bdAddress(): string
    {
        [$area, $city, $postCode] = fake()->randomElement(self::BD_URBAN_AREAS);

        return sprintf('House %d, Road %d, %s, %s %s', fake()->numberBetween(1, 120), fake()->numberBetween(1, 30), $area, $city, $postCode);
    }

    protected function bdPermanentAddress(): string
    {
        [$upazila, $district] = fake()->randomElement(self::BD_HOME_DISTRICTS);

        $village = fake()->randomElement(['Rampur', 'Krishnapur', 'Shibpur', 'Narayanpur', 'Islampur', 'Gopalpur', 'Madhabpur', 'Sonapur', 'Kashimpur', 'Charbari']);

        return sprintf('Village: %s, Upazila: %s, District: %s', $village, $upazila, $district);
    }

    /** 10-digit smart-card national ID number. */
    protected function bdNationalId(): string
    {
        return fake()->numberBetween(1, 9).fake()->numerify('#########');
    }

    /**
     * A value from $pool not yet used in this test / process, for columns with a
     * unique index. Once the pool is exhausted it falls back to a pool value with a
     * unique numeric suffix, so large factory batches never hit unique violations.
     *
     * @param  list<string>  $pool
     */
    protected function uniqueFromPool(array $pool): string
    {
        try {
            return fake()->unique()->randomElement($pool);
        } catch (OverflowException) {
            return fake()->randomElement($pool).' '.fake()->unique()->numberBetween(2, 999999);
        }
    }
}
