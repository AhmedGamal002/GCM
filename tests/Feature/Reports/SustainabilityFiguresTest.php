<?php

namespace Tests\Feature\Reports;

use App\Domain\Reports\Sustainability\SustainabilityReportContent;
use App\Models\Company;
use App\Models\Driver;
use App\Models\IntermediateFacility;
use App\Models\MainService;
use App\Models\Project;
use App\Models\SubService;
use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Tests\Feature\Trips\TripTestCase;

/**
 * Part 8.5 — the sustainability report's numbers, checked against a small set worked out by hand (the part's
 * "done when": the diversion figures verified manually on known data). November 2026, a monthly report:
 *
 *  trip  sub-service   quantity   facility (efficiency)  date   vehicle driver   counts?
 *  T1    General       10 t       Recycler A (60%)       03     V1      D1        yes → 6 t recycled
 *  T2    General        4 t       Riyadh Landfill (—)    03     V1      D1        yes → landfilled
 *  T3    General        6 t       none                   10     V2      D2        yes → landfilled
 *  T4    Cardboard      2 t       Recycler B (100%)      29     V2      D1        yes → 2 t recycled
 *  T5    Sewage (tank) 16 m³=5 t  Riyadh Landfill (—)    15     V3      D3        yes → landfilled
 *  T6    General      100 t       —                      cancelled                no (ج2)
 *  T7    General       50 t       —                      awaiting approval        no (completed only)
 *  T8    Water supply   8 t       —                      supplying service        no (ج11)
 *  T9    General        7 t       —                      20 October               no (outside the period)
 *  T10   Old stream     1 t       —                      5 October                no — but listed in the table (0)
 *
 * General: 20 t, 3 trips (1 recycled, 2 landfilled), 6 t recycled, 14 t landfilled, 30%.
 * Totals: 27 t = 27,000 kg (solid 22,000 + sewage 16 m³), 8 t recycled → 29.6%.
 */
class SustainabilityFiguresTest extends TripTestCase
{
    private SubService $sewage;

    private SubService $oldStream;

    private array $report;

    protected function setUp(): void
    {
        parent::setUp();

        $recyclerA = IntermediateFacility::factory()->recycling(60)->create(['name' => 'Recycler A']);
        $recyclerB = IntermediateFacility::factory()->recycling(100)->create(['name' => 'Recycler B']);
        $this->sewage = SubService::factory()->forService($this->service)->create(['name' => 'Sewage 16 CBM', 'asset_type' => 'tank']);
        $this->oldStream = SubService::factory()->forService($this->service)->create(['name' => 'Old stream']);
        $supply = MainService::factory()->supplying()->create(['name' => 'Water supply']);
        $water = SubService::factory()->forService($supply)->create(['name' => 'Water', 'asset_type' => 'tank']);

        [$v1, $v2, $v3] = Vehicle::factory()->count(3)->create()->all();
        [$d1, $d2, $d3] = Driver::factory()->count(3)->create()->all();

        $trip = fn (array $a) => Trip::factory()->forProject($this->project)->create(array_merge([
            'status' => Trip::STATUS_COMPLETED,
            'main_service_id' => $this->service->id,
            'sub_service_id' => $this->sub->id,
            'vehicle_id' => $v1->id,
            'driver_id' => $d1->id,
        ], $a));

        $trip(['quantity_ton' => 10, 'quantity_cbm' => 32, 'intermediate_facility_id' => $recyclerA->id, 'trip_at' => '2026-11-03 08:00:00']);
        $trip(['quantity_ton' => 4, 'intermediate_facility_id' => $this->facility->id, 'trip_at' => '2026-11-03 14:00:00']);
        $trip(['quantity_ton' => 6, 'vehicle_id' => $v2->id, 'driver_id' => $d2->id, 'trip_at' => '2026-11-10 09:00:00']);
        $trip(['sub_service_id' => $this->receiptSub->id, 'quantity_ton' => 2, 'intermediate_facility_id' => $recyclerB->id, 'vehicle_id' => $v2->id, 'trip_at' => '2026-11-29 09:00:00']);
        $trip(['sub_service_id' => $this->sewage->id, 'quantity_cbm' => 16, 'intermediate_facility_id' => $this->facility->id, 'vehicle_id' => $v3->id, 'driver_id' => $d3->id, 'trip_at' => '2026-11-15 09:00:00']);
        $trip(['quantity_ton' => 100, 'status' => Trip::STATUS_CANCELLED, 'trip_at' => '2026-11-04 09:00:00']);
        $trip(['quantity_ton' => 50, 'status' => Trip::STATUS_AWAITING_CLIENT_APPROVAL, 'trip_at' => '2026-11-04 09:00:00']);
        $trip(['main_service_id' => $supply->id, 'sub_service_id' => $water->id, 'quantity_ton' => 8, 'trip_at' => '2026-11-05 09:00:00']);
        $trip(['quantity_ton' => 7, 'trip_at' => '2026-10-20 09:00:00']);
        $trip(['sub_service_id' => $this->oldStream->id, 'quantity_ton' => 1, 'trip_at' => '2026-10-05 09:00:00']);

        $params = SustainabilityReportContent::freeze(Request::create('/', 'GET', ['period' => 'custom', 'date_from' => '2026-11-01', 'date_to' => '2026-11-30']));
        $this->report = SustainabilityReportContent::build($this->admin, $params, SustainabilityReportContent::DETAILED);
    }

    public function test_a_whole_calendar_month_is_a_monthly_report(): void
    {
        $this->assertTrue(SustainabilityReportContent::freeze(Request::create('/', 'GET', ['period' => 'custom', 'date_from' => '2026-11-01', 'date_to' => '2026-11-30']))['monthly']);
        $this->assertFalse(SustainabilityReportContent::freeze(Request::create('/', 'GET', ['period' => 'custom', 'date_from' => '2026-11-02', 'date_to' => '2026-11-30']))['monthly']);
        $this->assertFalse(SustainabilityReportContent::freeze(Request::create('/', 'GET', ['period' => 'custom', 'date_from' => '2026-10-01', 'date_to' => '2026-11-30']))['monthly']);

        $this->travelTo('2026-11-18 10:00:00');
        $month = SustainabilityReportContent::freeze(Request::create('/', 'GET', ['period' => 'month', 'company_id' => 5, 'status' => 'cancelled']));
        $this->assertSame(['period' => 'custom', 'date_from' => '2026-11-01', 'date_to' => '2026-11-18', 'company_id' => 5, 'monthly' => true], $month,
            'a relative period is frozen into dates; the status filter is not kept (completed trips only)');
    }

    public function test_the_period_totals(): void
    {
        $f = $this->report['figures'];

        $this->assertSame(27000, $f['total_kg']);
        $this->assertSame(22000, $f['solid_kg']);
        $this->assertEquals(16.0, $f['sewage_cbm']);
        $this->assertSame(5, $f['trips']);
        $this->assertSame(3, $f['vehicles']);
        $this->assertSame(3, $f['drivers']);
        $this->assertSame(3, $f['facilities']);
        $this->assertSame(8000, $f['recycled_kg']);
        $this->assertSame(19000, $f['landfilled_kg']);
        $this->assertEquals(29.6, $f['diversion_rate']);
        $this->assertSame(['name' => 'General collection', 'kg' => 20000], $f['top_sub_service']);
        $this->assertSame(['date' => '2026-11-03', 'trips' => 2], $f['busiest_day']);
        $this->assertSame(['week' => 1, 'kg' => 14000], $f['top_week']);
    }

    public function test_one_letter_per_sub_service_most_transported_first(): void
    {
        $letters = $this->report['figures']['letters'];

        $this->assertSame([1, 2, 3], array_column($letters, 'number'));
        $this->assertSame(['General collection', 'Sewage 16 CBM', 'Cardboard collection'], array_column($letters, 'name'));

        $general = $letters[0];
        $this->assertEquals(20.0, $general['tons']);
        $this->assertSame(3, $general['trips']);
        $this->assertSame(1, $general['recycled_trips']);
        $this->assertSame(2, $general['landfilled_trips']);
        $this->assertEquals(6.0, $general['recycled_tons']);
        $this->assertEquals(14.0, $general['landfilled_tons']);
        $this->assertEquals(30.0, $general['diversion_rate']);
        $this->assertSame(['Recycler A', 'Riyadh Landfill'], $general['facilities'], 'the facilities the trips went to, once each');

        $sewage = $letters[1];
        $this->assertEquals(5.0, $sewage['tons'], '16 m³ × 0.3125');
        $this->assertEquals(16.0, $sewage['cbm']);
        $this->assertEquals(0.0, $sewage['diversion_rate'], 'a facility with no efficiency recycles nothing');

        $cardboard = $letters[2];
        $this->assertEquals(100.0, $cardboard['diversion_rate']);
        $this->assertSame(['Recycler B'], $cardboard['facilities']);
    }

    public function test_the_services_table_lists_every_stream_ever_served_by_week(): void
    {
        $table = $this->report['figures']['services'];

        $this->assertTrue($table['monthly']);
        $this->assertSame(['Cardboard collection', 'General collection', 'Old stream', 'Sewage 16 CBM'], array_column($table['rows'], 'name'));
        $byName = array_column($table['rows'], null, 'name');
        $this->assertSame([14000, 6000, 0, 0, 0], $byName['General collection']['weeks']);
        $this->assertSame([0, 0, 0, 0, 2000], $byName['Cardboard collection']['weeks'], 'the 29th is week 5');
        $this->assertSame([0, 0, 5000, 0, 0], $byName['Sewage 16 CBM']['weeks']);
        $this->assertSame(0, $byName['Old stream']['kg'], 'served before the period: listed with nothing');
        $this->assertSame(['weeks' => [14000, 6000, 5000, 0, 2000], 'kg' => 27000], $table['totals']);
        $this->assertSame('Week 5 (29–30)', $this->report['weeks'][4]);
    }

    public function test_the_cover(): void
    {
        $this->assertSame('Sustainability Report', $this->report['title']);
        $this->assertSame('All clients — all projects', $this->report['scope']);
        $this->assertSame('2026-11-01 to 2026-11-30', $this->report['period_label']);
        $this->assertSame(['General collection', 'Sewage 16 CBM', 'Cardboard collection'], $this->report['services_covered']);
        $this->assertSame($this->admin->name, $this->report['exported_by']);
    }

    public function test_the_documents_follow_their_letter_oldest_first(): void
    {
        $params = SustainabilityReportContent::freeze(Request::create('/', 'GET', ['period' => 'custom', 'date_from' => '2026-11-01', 'date_to' => '2026-11-30']));
        $by = SustainabilityReportContent::tripsByLetter($this->admin, $params);

        $dates = fn (int $sub) => Trip::query()->whereIn('id', $by[$sub])->orderBy('trip_at')->pluck('trip_at')->map->format('d H')->all();
        $this->assertCount(3, $by[$this->sub->id]);
        $this->assertSame(['03 08', '03 14', '10 09'], $dates($this->sub->id));
        $this->assertSame(Trip::query()->whereIn('id', $by[$this->sub->id])->orderBy('trip_at')->pluck('id')->all(), $by[$this->sub->id]);
        $this->assertArrayNotHasKey($this->oldStream->id, $by);
    }

    public function test_a_client_counts_only_its_own_trips_and_reads_only_its_own_company(): void
    {
        $other = Project::factory()->for(Company::factory()->create(['prefix' => 'OTH', 'name' => 'Other Co']))->create();
        Trip::factory()->forProject($other)->create([
            'status' => Trip::STATUS_COMPLETED, 'main_service_id' => $this->service->id, 'sub_service_id' => $this->sub->id,
            'quantity_ton' => 500, 'trip_at' => '2026-11-12 09:00:00',
        ]);

        $params = SustainabilityReportContent::freeze(Request::create('/', 'GET', [
            'period' => 'custom', 'date_from' => '2026-11-01', 'date_to' => '2026-11-30', 'company_id' => $other->company_id,
        ]));
        $client = SustainabilityReportContent::build($this->clientManager, $params, SustainabilityReportContent::SUMMARY);

        $this->assertSame(0, $client['figures']['trips'], 'another company\'s id finds none of its trips');
        $this->assertSame('Al Nakheel — All projects', $client['scope'], 'and never prints its name');

        $own = SustainabilityReportContent::build($this->clientManager, array_diff_key($params, ['company_id' => 1]), SustainabilityReportContent::SUMMARY);
        $this->assertSame(27000, $own['figures']['total_kg']);
        $this->assertSame('Sustainability Summary Report', $own['title']);
    }
}
