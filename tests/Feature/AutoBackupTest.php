<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BackupSchedule;
use App\Support\MysqlTools;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

class AutoBackupTest extends BulkAppropriationTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/tbms-backups-' . uniqid();
        File::makeDirectory($this->dir, 0755, true);
        config(['backup.path' => $this->dir, 'backup.timezone' => 'UTC']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function autoBackupAt(string $when): void
    {
        $time = Carbon::parse($when);
        $file = $this->dir . '/backup_auto_' . $time->format('Y-m-d_H-i-s') . '.sql';
        file_put_contents($file, '-- backup');
        touch($file, $time->timestamp);
    }

    public function test_backup_is_due_when_there_is_none()
    {
        Carbon::setTestNow('2026-12-22 09:00');
        $this->assertTrue(BackupSchedule::isDue());
    }

    public function test_backup_is_due_at_four_pm_and_not_again_that_day()
    {
        $this->autoBackupAt('2026-12-21 16:00');
        Carbon::setTestNow('2026-12-22 15:59');
        $this->assertFalse(BackupSchedule::isDue());
        Carbon::setTestNow('2026-12-22 16:00');
        $this->assertTrue(BackupSchedule::isDue());
        $this->autoBackupAt('2026-12-22 16:00');
        Carbon::setTestNow('2026-12-22 23:00');
        $this->assertFalse(BackupSchedule::isDue());
    }

    public function test_missed_backup_is_caught_up_when_the_pc_is_back_on()
    {
        $this->autoBackupAt('2026-12-20 16:00');            // PC was off at 4 PM on the 21st
        Carbon::setTestNow('2026-12-22 08:15');
        $this->assertTrue(BackupSchedule::isDue());
    }

    public function test_manual_backups_do_not_count_as_automatic()
    {
        file_put_contents($this->dir . '/backup_2026-12-22_10-00-00.sql', '-- manual');
        Carbon::setTestNow('2026-12-22 17:00');
        $this->assertNull(BackupSchedule::latestAutoBackup());
        $this->assertTrue(BackupSchedule::isDue());
    }

    public function test_scheduler_running_is_based_on_a_recent_heartbeat()
    {
        Carbon::setTestNow('2026-12-22 10:00');
        $this->assertFalse(BackupSchedule::schedulerRunning());
        BackupSchedule::recordHeartbeat();
        Carbon::setTestNow('2026-12-22 10:04');
        $this->assertTrue(BackupSchedule::schedulerRunning());
        Carbon::setTestNow('2026-12-22 10:10');
        $this->assertFalse(BackupSchedule::schedulerRunning());
    }

    public function test_schedule_has_heartbeat_and_a_backup_check_every_15_minutes()
    {
        $events = collect(app(Schedule::class)->events());
        $backup = $events->first(fn ($e) => str_contains((string) $e->command, 'backup:database'));

        $this->assertNotNull($backup);
        $this->assertSame('*/15 * * * *', $backup->expression);
        $this->assertStringContainsString('--keep=7', $backup->command);

        Carbon::setTestNow('2026-12-22 16:15');
        $this->assertTrue($backup->filtersPass(app()));
        $this->autoBackupAt('2026-12-22 16:00');
        $this->assertFalse($backup->filtersPass(app()));

        $heartbeat = $events->first(fn ($e) => $e->description === BackupSchedule::HEARTBEAT_TASK);
        $this->assertNotNull($heartbeat);
        $this->assertSame('* * * * *', $heartbeat->expression);
    }

    public function test_mysql_tools_prefer_the_running_server_version()
    {
        foreach (['mysql-8.0.30-winx64', 'mysql-8.4.3-winx64', 'mysql-9.6.0-winx64'] as $v) {
            File::makeDirectory("{$this->dir}/$v/bin", 0755, true);
            file_put_contents("{$this->dir}/$v/bin/mysqldump.exe", '');
        }
        $root = $this->dir . '/*/bin';

        $this->assertStringContainsString('mysql-8.4.3-winx64', MysqlTools::find('mysqldump', '8.4.3', [$root]));
        $this->assertStringContainsString('mysql-9.6.0-winx64', MysqlTools::find('mysqldump', null, [$root]));
        $this->assertStringContainsString('mysql-9.6.0-winx64', MysqlTools::find('mysqldump', '5.7.1', [$root]));
        $this->assertNull(MysqlTools::find('mysql', null, [$root], false));
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
        return $user;
    }

    public function test_backups_page_explains_how_to_turn_on_automatic_backups()
    {
        Carbon::setTestNow('2026-12-22 10:00');
        $this->actingAs($this->superAdmin())->get(route('backup.index'))
            ->assertOk()
            ->assertSee('Automatic backups')
            ->assertSee('Not running')
            ->assertSee('setup-backup-scheduler.bat')
            ->assertSee('4:00 PM');
    }

    public function test_backups_page_shows_running_and_the_last_automatic_backup()
    {
        $this->autoBackupAt('2026-12-21 16:00');
        Carbon::setTestNow('2026-12-22 10:00');
        BackupSchedule::recordHeartbeat();

        $this->actingAs($this->superAdmin())->get(route('backup.index'))
            ->assertOk()
            ->assertSee('Running')
            ->assertDontSee('Not running')
            ->assertSee('backup_auto_2026-12-21_16-00-00.sql')
            ->assertSee('Dec 22, 2026 4:00 PM');   // next backup
    }

    public function test_backups_page_warns_when_backups_have_stopped()
    {
        $this->autoBackupAt('2026-12-18 16:00');
        Carbon::setTestNow('2026-12-22 10:00');
        $this->actingAs($this->superAdmin())->get(route('backup.index'))
            ->assertOk()
            ->assertSee('No automatic backup for 3 days');
    }

    public function test_four_pm_means_four_pm_in_the_philippines()
    {
        config(['backup.timezone' => 'Asia/Manila']);
        $this->assertSame('Asia/Manila', BackupSchedule::timezone());
        $this->autoBackupAt('2026-12-21 16:00');                 // file names are in Philippine time

        Carbon::setTestNow(Carbon::parse('2026-12-22 07:59', 'UTC'));   // 3:59 PM in Manila
        $this->assertFalse(BackupSchedule::isDue());
        Carbon::setTestNow(Carbon::parse('2026-12-22 08:00', 'UTC'));   // 4:00 PM in Manila
        $this->assertTrue(BackupSchedule::isDue());
        $this->assertSame('backup_auto_2026-12-22_16-00-00.sql', BackupSchedule::newAutoBackupName());
    }

    public function test_a_failed_backup_leaves_no_file_so_it_is_retried()
    {
        // The test database is SQLite and there is no MySQL server here, so the backup fails.
        config(['database.connections.mysql.host' => '127.0.0.1', 'database.connections.mysql.port' => 1]);
        $this->artisan('backup:database')->assertExitCode(1);

        $this->assertSame([], glob($this->dir . '/backup_auto_*'));
        $this->assertTrue(BackupSchedule::isDue());
    }

    public function test_mysqldump_writes_straight_to_the_file_and_keeps_warnings_out()
    {
        $command = MysqlTools::dumpCommand('C:/mysql/bin/mysqldump.exe', [
            'host' => '127.0.0.1', 'port' => 3306, 'username' => 'root', 'password' => 'secret', 'database' => 'tbms_new',
        ], 'C:/backups/b.sql');

        $this->assertStringContainsString('--result-file=', $command);
        $this->assertStringNotContainsString('>', $command);
        $this->assertStringContainsString('tbms_new', $command);
    }

    public function test_a_cut_off_dump_is_not_accepted_as_a_backup()
    {
        $partial = $this->dir . '/partial.sql';
        file_put_contents($partial, "-- MySQL dump 10.13\nINSERT INTO `allotments` VALUES (1,");
        $complete = $this->dir . '/complete.sql';
        file_put_contents($complete, "-- MySQL dump 10.13\nINSERT INTO t VALUES (1);\n-- Dump completed on 2026-12-22 16:00:05\n");

        $this->assertFalse(MysqlTools::dumpLooksComplete($partial));
        $this->assertTrue(MysqlTools::dumpLooksComplete($complete));
        $this->assertFalse(MysqlTools::dumpLooksComplete($this->dir . '/missing.sql'));
    }

    public function test_unfinished_backup_files_never_count()
    {
        file_put_contents($this->dir . '/backup_auto_2026-12-22_16-00-00.sql.part', '-- half');
        Carbon::setTestNow('2026-12-22 17:00');
        $this->assertNull(BackupSchedule::latestAutoBackup());
        $this->assertTrue(BackupSchedule::isDue());
    }

    public function test_hourly_update_check_cannot_pile_up()
    {
        $check = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'update:check'));
        $this->assertNotNull($check);
        $this->assertTrue($check->withoutOverlapping);
        $this->assertTrue($check->runInBackground);
    }
}
