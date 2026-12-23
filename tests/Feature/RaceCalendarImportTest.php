<?php

namespace Tests\Feature;

use App\Filament\Resources\RaceResource\Pages\ListRaces;
use App\Models\Race;
use App\Models\StageRace;
use App\Models\User;
use App\Services\RaceCalendarImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class RaceCalendarImportTest extends TestCase
{
    use RefreshDatabase;

    private const CSV = "Nome;Data;Tipo;Importanza;Corridori;Scadenza\n"
        . "Milano-Sanremo 2027;2027-03-20;classica;1.5;9;2027-03-20 10:00\n"
        . "Strade Bianche 2027;06/03/2027;classica;1;8;06/03/2027 09:30\n"
        . "Gran Premio minore 2027;2027-04-12;classica;0,5;6;2027-04-12 09:00\n"
        . "Cronometro di Prova;2027-05-01;cronometro;;;\n";

    private RaceCalendarImporter $importer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importer = new RaceCalendarImporter();
    }

    public function test_parses_rows_with_defaults_and_italian_formats(): void
    {
        $result = $this->importer->parse(self::CSV);

        $this->assertNull($result['error']);
        $rows = collect($result['rows'])->keyBy('name');
        $this->assertCount(4, $rows);
        $this->assertTrue($rows->every(fn ($r) => empty($r['errors']) && !$r['skipped']));

        $this->assertSame('2027-03-06', $rows['Strade Bianche 2027']['date']);
        $this->assertSame('2027-03-06 09:30:00', $rows['Strade Bianche 2027']['deadline']);
        $this->assertSame(0.5, $rows['Gran Premio minore 2027']['importance']);

        // Colonne vuote: importanza 1, 9 corridori, scadenza la mattina della gara alle 10
        $crono = $rows['Cronometro di Prova'];
        $this->assertSame(1.0, $crono['importance']);
        $this->assertSame(9, $crono['lineup_size']);
        $this->assertSame('2027-05-01 10:00:00', $crono['deadline']);
    }

    public function test_reports_errors_per_row(): void
    {
        $csv = "Nome;Data;Tipo;Importanza;Corridori;Scadenza\n"
            . ";2027-03-20;classica;;;\n"
            . "Gara A;31/02/2027;classica;;;\n"
            . "Gara B;2027-03-20;volata;;;\n"
            . "Gara C;2027-03-20;classica;4;0;domani\n"
            . "Gara D;2027-03-20;classica;;;\n"
            . "gara d;2027-03-21;classica;;;\n";

        $rows = $this->importer->parse($csv)['rows'];

        $this->assertSame(['Nome mancante'], $rows[0]['errors']);
        $this->assertStringContainsString('Data non valida', $rows[1]['errors'][0]);
        $this->assertStringContainsString('Tipo non valido', $rows[2]['errors'][0]);
        $this->assertCount(3, $rows[3]['errors']); // importanza, corridori, scadenza
        $this->assertSame([], $rows[4]['errors']);
        $this->assertSame(['Nome ripetuto nel file (riga 6)'], $rows[5]['errors']);
        $this->assertSame(7, $rows[5]['line']);
    }

    public function test_rejects_files_without_required_columns(): void
    {
        $this->assertNotNull($this->importer->parse("Gara;Giorno\nX;2027-01-01\n")['error']);
        $this->assertNotNull($this->importer->parse("Nome;Data;Tipo\n")['error']);
    }

    public function test_comma_separated_files_and_excel_bom_work(): void
    {
        $rows = $this->importer->parse("\xEF\xBB\xBFNome,Data,Tipo\nGara E,2027-06-01,tappa\n")['rows'];

        $this->assertSame('Gara E', $rows[0]['name']);
        $this->assertSame([], $rows[0]['errors']);
    }

    public function test_create_skips_invalid_and_existing_races(): void
    {
        Race::create(['name' => 'Milano-Sanremo 2027', 'date' => '2027-03-20', 'type' => 'classica', 'lineup_size' => 9, 'status' => 'upcoming']);

        $rows = $this->importer->parse(self::CSV . "Rotta;2027-13-01;classica;;;\n")['rows'];
        $this->assertTrue($rows[0]['skipped']);

        $this->assertSame(3, $this->importer->create($rows));
        $this->assertSame(4, Race::count());

        $minor = Race::where('name', 'Gran Premio minore 2027')->sole();
        $this->assertSame('upcoming', $minor->status);
        $this->assertSame(0.5, $minor->importance);
        $this->assertSame(6, $minor->lineup_size);

        // Reimportare lo stesso file non crea doppioni
        $this->assertSame(0, $this->importer->create($this->importer->parse(self::CSV)['rows']));
    }

    public function test_admin_imports_the_calendar_with_preview(): void
    {
        $admin = User::factory()->create(['email' => config('app.admin_email')]);
        $file = UploadedFile::fake()->createWithContent('calendario.csv', self::CSV);

        $page = Livewire::actingAs($admin)
            ->test(ListRaces::class)
            ->callAction('importRaces', data: ['csv_file' => $file])
            ->assertHasNoActionErrors();

        $this->assertCount(4, $page->get('calendarPreview'));
        $this->assertSame(0, Race::count());

        $page->assertActionMounted('confirmImportRaces')
            ->assertSee('Anteprima calendario')
            ->assertSee('Da creare')
            ->callMountedAction();

        $this->assertSame(4, Race::count());
        $this->assertSame([], $page->get('calendarPreview'));
    }

    public function test_bulk_open_lineups_only_touches_upcoming_single_races(): void
    {
        $admin = User::factory()->create(['email' => config('app.admin_email')]);
        $upcoming = Race::create(['name' => 'A', 'date' => '2027-03-01', 'type' => 'classica', 'lineup_size' => 9, 'status' => 'upcoming']);
        $completed = Race::create(['name' => 'B', 'date' => '2027-03-02', 'type' => 'classica', 'lineup_size' => 9, 'status' => 'completed']);
        $tour = StageRace::create(['name' => 'Tour', 'stages_count' => 1, 'start_date' => '2027-07-01', 'lineup_size' => 8, 'lineup_deadline' => '2027-07-01 10:00', 'importance' => 1]);
        $tour->generateStages();
        $stage = $tour->stages()->first();
        $stage->update(['status' => 'upcoming']);

        Livewire::actingAs($admin)
            ->test(ListRaces::class)
            ->callTableBulkAction('openLineups', [$upcoming, $completed, $stage]);

        $this->assertSame('lineup_open', $upcoming->fresh()->status);
        $this->assertSame('completed', $completed->fresh()->status);
        $this->assertSame('upcoming', $stage->fresh()->status);
    }
}
