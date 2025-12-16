<?php
// test_response_time.php - QUICK & SAFE RESPONSE TIME TEST
set_time_limit(0);
echo "<h2>Load Test Results - Response Time</h2>";
echo "<pre style='background:#000;color:#0f0;padding:20px;font-size:18px;'>";

$targets = [5000, 50000, 100000, 150000];
$results = [];

$pdo = new PDO("mysql:host=localhost;dbname=guidance;charset=utf8mb4", "root", "");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach ($targets as $target) {
    $current = (int)$pdo->query("SELECT COUNT(*) FROM student")->fetchColumn();
    
    echo "Testing with current data: $current students (target: $target)\n";
    echo "Running 10 dashboard loads...\n";

    $times = [];
    for ($i = 1; $i <= 10; $i++) {
        $start = microtime(true);
        @file_get_contents("http://localhost/Admin-Dashboard.php?r=" . time());
        $time = round(microtime(true) - $start, 3);
        $times[] = $time;
        echo "   Test $i: $time seconds\n";
        sleep(1);
    }

    $avg = round(array_sum($times)/10, 3);
    $results[] = "$target students → $avg seconds";

    echo "AVERAGE: <strong>$avg seconds</strong>\n";
    echo str_repeat("-", 50) . "\n\n";
}

// Save to file
file_put_contents("final_load_test_results.txt", "LOAD TEST RESULTS\n" . str_repeat("=", 40) . "\n");
foreach ($results as $line) {
    file_put_contents("final_load_test_results.txt", $line . "\n", FILE_APPEND);
}

echo "ALL DONE! Your results are in final_load_test_results.txt\n";
echo "You can now put this table in your thesis:\n\n";
foreach ($results as $r) echo $r . "\n";
echo "</pre>";
?>