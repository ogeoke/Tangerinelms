<?php
// The scheduler remembers when a task last ran (table task_runs) on real databases: the first run adds the row, the next ones change it, and a task that has
// just run is not due again until its interval is over. INVENTED data only. Usage (DB_* set): php run_scheduler_runs.php
require __DIR__ . '/harness.php';
require_once _base_ . '/scheduler/TaskInterface.php';
require_once _base_ . '/scheduler/AbstractTask.php';

class ProbeTask extends AbstractTask
{
    protected int $intervalMinutes = 60;
    public function getName(): string { return 'Probe Task'; }
    public function run(): array { $this->lastRunTimestamp = time(); $this->logLastRunTimestamp(); return ['success' => true, 'message' => 'ok']; }
}
$mssql = Seed::mssql();
Seed::exec($mssql ? "IF OBJECT_ID('task_runs','U') IS NULL CREATE TABLE task_runs (task_name NVARCHAR(255) NOT NULL PRIMARY KEY, last_run DATETIME NULL)" : 'CREATE TABLE IF NOT EXISTS task_runs (task_name VARCHAR(255) NOT NULL PRIMARY KEY, last_run DATETIME NULL)');
Seed::exec($mssql ? "IF OBJECT_ID('core_scheduler_tasks','U') IS NULL CREATE TABLE core_scheduler_tasks (id INT IDENTITY(1,1) PRIMARY KEY, task_name NVARCHAR(255) NOT NULL, enabled TINYINT DEFAULT 1, interval_minutes INT NULL, description NVARCHAR(MAX) NULL, created_at DATETIME DEFAULT GETDATE(), updated_at DATETIME DEFAULT GETDATE())" : 'CREATE TABLE IF NOT EXISTS core_scheduler_tasks (id INT AUTO_INCREMENT PRIMARY KEY, task_name VARCHAR(255) NOT NULL UNIQUE, enabled TINYINT DEFAULT 1, interval_minutes INT NULL, description LONGTEXT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
Seed::exec("DELETE FROM task_runs WHERE task_name = 'Probe Task'");
Seed::exec("DELETE FROM core_scheduler_tasks WHERE task_name = 'Probe Task'");
Seed::insert('core_scheduler_tasks', ['task_name' => 'Probe Task', 'enabled' => 1, 'interval_minutes' => 60]);
$count = function (string $sql): int { return (int)array_values(Seed::all($sql)[0])[0]; };
$A = 'scheduler';
check($A, 'a task that has never run is due; after its first run the run is recorded (one row) and it is not due again within its interval', function () use ($count) {
    $now = new DateTime();
    $first = (new ProbeTask())->isDue($now);
    (new ProbeTask())->run();
    $rows = $count("SELECT COUNT(*) FROM task_runs WHERE task_name = 'Probe Task'");
    $second = (new ProbeTask())->isDue(new DateTime());

    return $first === true && $rows === 1 && $second === false ? true : json_encode([$first, $rows, $second]);
});
check($A, 'a later run changes the same row (never a second one), and a task whose interval is over is due again', function () use ($count) {
    Seed::exec("UPDATE task_runs SET last_run = '" . date('Y-m-d H:i:s', time() - 7200) . "' WHERE task_name = 'Probe Task'");
    $due = (new ProbeTask())->isDue(new DateTime());
    (new ProbeTask())->run();
    (new ProbeTask())->run();
    $rows = $count("SELECT COUNT(*) FROM task_runs WHERE task_name = 'Probe Task'");
    $recent = abs(strtotime((string)Seed::all("SELECT last_run FROM task_runs WHERE task_name = 'Probe Task'")[0]['last_run']) - time()) < 5;

    return $due === true && $rows === 1 && $recent && (new ProbeTask())->isDue(new DateTime()) === false ? true : json_encode([$due, $rows, $recent]);
});
finish(__DIR__ . '/out/scheduler_runs_' . getDatabaseDriver() . '.json');
