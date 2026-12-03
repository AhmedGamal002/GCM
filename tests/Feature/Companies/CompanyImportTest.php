<?php

namespace Tests\Feature\Companies;

use App\Domain\Companies\Import\CompanyImport;
use App\Domain\Companies\Import\CompanySheet;
use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Client companies from an Excel sheet: the template, the preview (saves nothing), the import (good rows in, bad rows
 * reported and downloadable), under the create form's rules and permissions. Every sheet here is a real .xlsx file.
 */
class CompanyImportTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->tenant = Tenant::create(['name' => 'GCM', 'slug' => 'gcm', 'status' => 'active']);
        app()->instance('tenant', $this->tenant);

        $this->admin = $this->actor('system_admin');
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function actor(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function path(string $bytes = ''): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        file_put_contents($path, $bytes);
        $this->files[] = $path;

        return $path;
    }

    /**
     * A sheet written the way a user would: headings on row 1, one list per row.
     *
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     */
    private function sheet(array $headings, array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headings, null, 'A1');
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $value) {
                if ($value === null) {
                    continue;
                }
                $cell = chr(65 + $c).($r + 2);
                is_string($value) && ! str_starts_with($value, '=')
                    ? $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING)
                    : $sheet->setCellValue($cell, $value);
            }
        }
        $path = $this->path();
        (new Xlsx($spreadsheet))->save($path);

        return $this->upload($path);
    }

    private function upload(string $path): UploadedFile
    {
        return new UploadedFile($path, 'companies.xlsx', null, null, true);
    }

    private function send(UploadedFile $file, bool $import = false, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin, 'web')
            ->post('/api/v1/companies/import'.($import ? '' : '/preview'), ['file' => $file], ['Accept' => 'application/json']);
    }

    public function test_the_template_has_the_forms_text_fields_and_can_be_filled_and_imported(): void
    {
        $response = $this->actingAs($this->admin, 'web')->get('/api/v1/companies/import/template')->assertOk();
        $path = $this->path($response->streamedContent());

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheet(0);
        $headings = array_filter($sheet->rangeToArray('A1:N1')[0]);
        $this->assertCount(14, $headings);
        $this->assertSame('Company name *', $headings[0]);
        $this->assertSame('Short name *', $headings[1]);
        // the format sits on the whole column, so whatever the user types in it follows it
        $format = fn (string $column) => $spreadsheet->getCellXfByIndex($sheet->getColumnDimension($column)->getXfIndex())->getNumberFormat()->getFormatCode();
        $this->assertSame('@', $format('D'), 'phones are typed as text');
        $this->assertSame('yyyy-mm-dd', $format('J'));

        // under the example row, which stays where it is
        $sheet->setCellValueExplicit('A3', 'Al Noor Construction', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B3', ' aln ', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('D3', '+966500000001', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('I3', '000123', DataType::TYPE_STRING);
        $sheet->setCellValue('J3', ExcelDate::PHPToExcel(new \DateTime('2026-03-04')));
        $sheet->setCellValueExplicit('K3', '2027-03-04', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('N3', "First <b>line</b>\nSecond", DataType::TYPE_STRING);
        (new Xlsx($spreadsheet))->save($path);

        $this->send($this->upload($path), true)->assertCreated()
            ->assertJsonPath('data.created.0.code', 'ALN-0001')
            ->assertJsonPath('data.rejected', [])
            ->assertJsonPath('data.rejected_file', null);

        $company = Company::query()->sole();
        $this->assertSame('ALN', $company->prefix);
        $this->assertSame('+966500000001', $company->phone);
        $this->assertSame('000123', $company->contract_number);
        $this->assertSame('2026-03-04', $company->contract_start_date->toDateString());
        $this->assertSame('2027-03-04', $company->contract_end_date->toDateString());
        $this->assertSame('active', $company->operational_status);
        $this->assertSame($this->admin->id, $company->updated_by);
        $this->assertStringContainsString('&lt;b&gt;line', $company->additional_data, 'the sheet holds plain text, not HTML');
        $this->assertStringContainsString('<p>Second</p>', $company->additional_data);
        $this->assertNull($company->logo);
    }

    public function test_the_templates_example_row_is_never_added(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $path = $this->path(CompanySheet::template());
            app()->setLocale('en');

            $sheet = IOFactory::load($path)->getSheet(0);
            $this->assertSame('XYZ', $sheet->getCell('B2')->getValue(), $locale);
            $this->assertSame('yyyy-mm-dd', $sheet->getStyle('J2')->getNumberFormat()->getFormatCode());

            // left untouched it is not a company, so the file holds none
            $this->send($this->upload($path), true)->assertUnprocessable()->assertJsonValidationErrors('file');
        }

        $this->assertSame(0, Company::query()->count());
    }

    public function test_the_example_row_is_a_valid_pattern_once_it_is_made_yours(): void
    {
        foreach (['en' => 'AAA', 'ar' => 'BBB'] as $locale => $prefix) {
            app()->setLocale($locale);
            $path = $this->path(CompanySheet::template());
            app()->setLocale('en');

            $spreadsheet = IOFactory::load($path);
            $spreadsheet->getSheet(0)->setCellValueExplicit('A2', 'Mine '.$prefix, DataType::TYPE_STRING);
            $spreadsheet->getSheet(0)->setCellValueExplicit('B2', $prefix, DataType::TYPE_STRING);
            (new Xlsx($spreadsheet))->save($path);

            $this->send($this->upload($path), true)->assertCreated()->assertJsonPath('data.rejected', []);
        }

        $this->assertSame(['active', 'active'], Company::query()->pluck('operational_status')->all());
    }

    public function test_arabic_headings_and_arabic_status_are_accepted(): void
    {
        $file = $this->sheet(['اسم الشركة *', 'الاسم المختصر *', 'الحالة التشغيلية'], [['شركة النور', 'NOR', 'معطّل']]);

        $this->send($file, true)->assertCreated();

        $this->assertSame('deactivated', Company::query()->sole()->operational_status);
    }

    public function test_the_preview_reports_each_row_and_saves_nothing(): void
    {
        Company::query()->create(['name' => 'Old', 'prefix' => 'OLD']);

        $file = $this->sheet(['name', 'prefix', 'email', 'contract_start_date', 'contract_end_date'], [
            ['Good', 'GOD', 'a@b.test', '2026-01-01', '2026-12-31'],
            ['Taken', 'old', null, null, null],
            [null, null, null, null, null],
            ['', 'AB', 'not-an-email', '2026-05-05', '2026-01-01'],
        ]);

        $response = $this->send($file)->assertOk()
            ->assertJsonPath('data.summary', ['total' => 3, 'valid' => 1, 'invalid' => 2])
            ->assertJsonPath('data.rows.0.errors', [])
            ->assertJsonPath('data.rows.1.row', 3)
            ->assertJsonPath('data.rows.1.errors', ['This short name is already used by another company.'])
            ->assertJsonPath('data.rows.2.row', 5);

        $this->assertCount(4, $response->json('data.rows.2.errors'), 'name, short name, e-mail and end date');
        $this->assertSame(1, Company::query()->count());
    }

    public function test_the_rejected_rows_can_be_downloaded_from_the_preview(): void
    {
        $encoded = $this->send($this->sheet(['name', 'prefix'], [['Good', 'GOD'], ['Bad', 'B1']]))
            ->assertOk()->json('data.rejected_file');

        $sheet = IOFactory::load($this->path(base64_decode($encoded)))->getSheet(0);
        $this->assertSame('Bad', $sheet->getCell('A2')->getValue());
        $this->assertSame('', (string) $sheet->getCell('A3')->getValue(), 'the good row is not in it');
        $this->assertSame(0, Company::query()->count());

        // nothing to download when every row is good
        $this->send($this->sheet(['name', 'prefix'], [['Good', 'GOD']]))->assertOk()->assertJsonPath('data.rejected_file', null);
    }

    public function test_a_repeated_short_name_keeps_the_first_good_row_only(): void
    {
        $file = $this->sheet(['name', 'prefix', 'email'], [
            ['Broken first', 'DUP', 'not-an-email'],
            ['Second', 'dup', null],
            ['Third', 'DUP', null],
            ['Other', 'OTH', null],
        ]);

        $response = $this->send($file, true)->assertCreated();

        $this->assertSame(['Second', 'Other'], Company::query()->orderBy('id')->pluck('name')->all());
        $this->assertSame([2, 4], array_column($response->json('data.rejected'), 'row'));
        $this->assertSame(['The short name DUP is repeated in the file (first used in row 3).'], $response->json('data.rejected.1.errors'));
    }

    public function test_the_rejected_file_holds_only_the_refused_rows_and_can_be_corrected_and_uploaded(): void
    {
        $file = $this->sheet(['name', 'prefix', 'phone'], [
            ['Good', 'GOD', '0500'],
            ['Bad', 'TOOLONG', '0511'],
        ]);

        $encoded = $this->send($file, true)->assertCreated()->json('data.rejected_file');
        $path = $this->path(base64_decode($encoded));
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheet(0);

        $this->assertSame('Reason', $sheet->getCell('O1')->getValue());
        $this->assertSame('Bad', $sheet->getCell('A2')->getValue());
        $this->assertSame('0511', $sheet->getCell('D2')->getValue());
        $this->assertSame('The short name must be exactly 3 English letters.', $sheet->getCell('O2')->getValue());
        $this->assertSame('', (string) $sheet->getCell('A3')->getValue());

        $sheet->setCellValueExplicit('B2', 'BAD', DataType::TYPE_STRING);
        (new Xlsx($spreadsheet))->save($path);

        $this->send($this->upload($path), true)->assertCreated()->assertJsonPath('data.rejected', []);
        $this->assertSame(['GOD', 'BAD'], Company::query()->orderBy('id')->pluck('prefix')->all());
    }

    public function test_uploading_the_same_file_again_adds_nothing(): void
    {
        $rows = [['One', 'ONE'], ['Two', 'TWO']];

        $this->send($this->sheet(['name', 'prefix'], $rows), true)->assertCreated();
        $this->send($this->sheet(['name', 'prefix'], $rows), true)->assertOk()->assertJsonPath('data.created', []);

        $this->assertSame(2, Company::query()->count());
    }

    public function test_numbers_dates_and_formulas_typed_into_excel_are_not_guessed(): void
    {
        $file = $this->sheet(['name', 'prefix', 'cr_number', 'tax_number', 'contract_start_date'], [
            ['Numbers', 'NUM', 1010101010, 300000000000003, null],
            ['Too long', 'LNG', 1234567890123456789, null, null],
            ['Free date', 'DAT', null, null, '03/04/2026'],
            ['=1+1', 'FRM', null, null, null],
        ]);

        $response = $this->send($file, true)->assertCreated();

        $company = Company::query()->sole();
        $this->assertSame('1010101010', $company->cr_number);
        $this->assertSame('300000000000003', $company->tax_number);
        $this->assertSame([3, 4, 5], array_column($response->json('data.rejected'), 'row'));
        $this->assertStringContainsString('too long', $response->json('data.rejected.0.errors.0'));
        $this->assertStringContainsString('YYYY-MM-DD', $response->json('data.rejected.1.errors.0'));
        $this->assertStringContainsString('formula', $response->json('data.rejected.2.errors.0'));

        // the refused formula is written back as text, never as a live formula
        $sheet = IOFactory::load($this->path(base64_decode($response->json('data.rejected_file'))))->getSheet(0);
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A4')->getDataType());
    }

    public function test_a_short_name_used_by_another_tenant_is_free_here(): void
    {
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other', 'status' => 'active']);
        app()->instance('tenant', $other);
        Company::query()->create(['name' => 'Theirs', 'prefix' => 'ALN']);
        app()->instance('tenant', $this->tenant);

        $this->send($this->sheet(['name', 'prefix'], [['Ours', 'ALN']]), true)->assertCreated();

        $this->assertSame($this->tenant->id, Company::query()->sole()->tenant_id);
    }

    public function test_a_file_that_is_not_the_template_is_refused_whole(): void
    {
        $unknown = $this->sheet(['name', 'prefix', 'phnoe'], [['A', 'AAA', '1']]);
        $this->send($unknown)->assertUnprocessable()->assertJsonValidationErrors('file');

        $missing = $this->sheet(['name'], [['A']]);
        $this->send($missing)->assertUnprocessable()->assertJsonValidationErrors('file');

        $empty = $this->sheet(['name', 'prefix'], []);
        $this->send($empty)->assertUnprocessable()->assertJsonValidationErrors('file');

        $notAWorkbook = $this->upload($this->path('name,prefix'));
        $this->send($notAWorkbook)->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->send(UploadedFile::fake()->create('companies.csv', 1))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->send(UploadedFile::fake()->create('companies.xlsx', 3000))->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_a_file_with_more_than_the_limit_is_refused_not_cut(): void
    {
        $rows = [];
        for ($i = 0; $i <= CompanySheet::MAX_ROWS; $i++) {
            $rows[] = ['Company '.$i, chr(65 + intdiv($i, 676)).chr(65 + intdiv($i, 26) % 26).chr(65 + $i % 26)];
        }

        $this->send($this->sheet(['name', 'prefix'], $rows), true)->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->assertSame(0, Company::query()->count());
    }

    public function test_data_entry_may_import(): void
    {
        $this->send($this->sheet(['name', 'prefix'], [['A', 'AAA']]), true, $this->actor('data_entry'))->assertCreated();
    }

    public function test_the_auditor_may_not_import(): void
    {
        $auditor = $this->actor('auditor');

        $this->send($this->sheet(['name', 'prefix'], [['A', 'AAA']]), true, $auditor)->assertForbidden();
        $this->send($this->sheet(['name', 'prefix'], [['A', 'AAA']]), false, $auditor)->assertForbidden();
        $this->actingAs($auditor, 'web')->getJson('/api/v1/companies/import/template')->assertForbidden();
        $this->actingAs($auditor, 'web')->get('/app/company/add/bulk')->assertForbidden();
        $this->assertSame(0, Company::query()->count());
    }

    public function test_the_page_opens_for_who_may_add_companies(): void
    {
        $this->withoutVite();

        $this->actingAs($this->admin, 'web')->get('/app/company/add/bulk')->assertOk()
            ->assertSee('companyImportForm', false)
            ->assertSee('companyImportColumns', false);
    }

    public function test_row_errors_are_arabic_in_the_arabic_interface(): void
    {
        $long = str_repeat('x', 600);
        $headings = ['name', 'prefix', 'business_sector', 'phone', 'email', 'address', 'location_url', 'operational_status', 'contract_number', 'contract_start_date', 'contract_end_date', 'cr_number', 'tax_number'];
        $file = $this->sheet($headings, [
            ['', 'A1', $long, $long, 'bad', $long, 'bad', 'bad', 'x', '2026-05-05', '2026-01-01', 'x', 'x'],
        ]);

        app()->setLocale('ar');
        $errors = app(CompanyImport::class)->preview($file->getRealPath())[0]['errors'];
        app()->setLocale('en');

        // every column is wrong, and each message names its own column
        $this->assertCount(12, $errors);
        $this->assertContains('يجب أن يتكون حقل رقم السجل التجاري من أرقام فقط.', $errors);
        foreach ($errors as $error) {
            // an untranslated message or field name shows up as English words
            $this->assertDoesNotMatchRegularExpression('/[a-z]{3,}/', $error);
        }
    }

    public function test_the_column_headings_stay_distinct_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $labels = array_column(CompanySheet::columns(), 'label');
            $this->assertSame($labels, array_unique($labels), $locale);
        }
        app()->setLocale('en');
    }
}
