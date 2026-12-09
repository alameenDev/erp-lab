<?php

namespace Tests\Unit;

use App\Services\HoribaEs60;
use PHPUnit\Framework\TestCase;

class HoribaAgeProfilesTest extends TestCase
{
    private function patient(string $birth, string $gender = 'Male', bool $estimated = false): object
    {
        return (object) ['dob' => new \DateTimeImmutable($birth), 'gender' => (object) ['gender_type' => $gender], 'dob_is_estimated' => $estimated];
    }

    public function test_age_boundaries_and_approval(): void
    {
        $date = new \DateTimeImmutable('2026-12-09');
        $cases = [
            ['2026-12-09','Male','M',true,null],
            ['2026-12-08','Male','M',true,'child'],
            ['2015-12-10','Female','F',true,'child'],
            ['2015-12-09','Female','F',true,'female'],
            ['2015-12-09','Male','M',true,'male'],
            ['2015-12-09','Male','M',false,null],
            ['2008-12-09','Male','M',false,'male'],
            ['1906-12-09','Male','M',true,'male'],
            ['1905-12-09','Male','M',true,null],
            ['2019-01-01','Male','F',true,null],
            ['2019-01-01','Female','',true,'child'],
            ['1990-01-01','Female','M',true,null],
        ];
        foreach ($cases as [$birth,$gender,$sex,$approved,$expected]) {
            self::assertSame($expected, HoribaEs60::selectProfile($this->patient($birth,$gender),$sex,$date,$approved), $birth.' '.$sex);
        }
        self::assertNull(HoribaEs60::selectProfile($this->patient('2019-01-01','Male',true),'M',$date,true));
        self::assertNull(HoribaEs60::selectProfile($this->patient('1990-01-01'),'M',null,true));
    }

    public function test_estimated_ages_and_unknown_analyzer_gender(): void
    {
        $date = new \DateTimeImmutable('2026-12-09');
        foreach ([[3,'Female','F','child'],[6,'Male','U','child'],[9,'Male','U','child'],[10,'Female','U','child'],[11,'Female','U','female'],[11,'Male','U','male'],[29,'Male','','male']] as [$age,$gender,$sex,$expected]) {
            $p = $this->patient($date->modify("-$age years")->format('Y-m-d'),$gender,true);
            $p->age = $age;
            $p->ageUnit = (object) ['unit_name'=>'Years'];
            $p->updated_at = $date;
            self::assertSame($expected, HoribaEs60::selectProfile($p,$sex,$date,true));
            if ($age < 18) self::assertNull(HoribaEs60::selectProfile($p,$sex,$date,false));
        }
        $p = $this->patient('2026-06-09','Female',true);
        $p->age = 6;
        $p->ageUnit = (object) ['unit_name'=>'Months'];
        $p->updated_at = $date;
        self::assertSame('child', HoribaEs60::selectProfile($p,'U',$date,true));
        self::assertNull(HoribaEs60::selectProfile($p,'M',$date,true));
        $p->ageUnit = null;
        self::assertNull(HoribaEs60::selectProfile($p,'U',$date,true));
        $p = $this->patient('2015-12-10','Male',true);
        $p->age = 11;
        $p->ageUnit = (object) ['unit_name'=>'Years'];
        $p->updated_at = $date;
        self::assertNull(HoribaEs60::selectProfile($p,'U',$date,true));
        $p = $this->patient('1997-04-07','Male');
        self::assertSame('male', HoribaEs60::selectProfile($p,'U',$date,true));
        self::assertNull(HoribaEs60::selectProfile($p,'F',$date,true));
    }

    public function test_ranges_and_research_only_parameters(): void
    {
        self::assertSame('4.3 - 11.9', HoribaEs60::referenceRange('WBC','child'));
        self::assertSame('203 - 484', HoribaEs60::referenceRange('PLT','child'));
        self::assertSame('35.0 - 46.0', HoribaEs60::referenceRange('HCT','child'));
        self::assertSame('13.1 - 16.7', HoribaEs60::referenceRange('HGB','male'));
        self::assertSame('12.0 - 15.1', HoribaEs60::referenceRange('HGB','female'));
        self::assertCount(18, HoribaEs60::CODES);
        self::assertCount(16, array_filter(HoribaEs60::CODES, fn ($code) => !HoribaEs60::researchOnly($code)));
        foreach (HoribaEs60::CODES as $code) {
            foreach (['child','male','female'] as $profile) {
                self::assertNotSame('',HoribaEs60::referenceRange($code,$profile));
            }
        }
        self::assertSame(['HORIBA instrument: HCT: L'], HoribaEs60::sourceFlags("R|5|^^^HCT^4544-3|34.2|1||L||F"));
    }
}
