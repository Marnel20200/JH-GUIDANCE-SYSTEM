<?php
$conn = new mysqli("localhost", "root", "", "guidance");
if ($conn->connect_error) die("Connection failed");

$num = 1000; // change this number
$password = password_hash("password", PASSWORD_DEFAULT);

$stmt1 = $conn->prepare("INSERT INTO account (UserName, Password, Role, IsActive) VALUES (?, ?, 'Student', 1)");
$stmt2 = $conn->prepare("INSERT INTO student (AccountID, FirstName, MiddleName, LastName, YearLevel, Course) VALUES (LAST_INSERT_ID(), ?, ?, ?, ?, ?)");

for ($i = 1; $i <= $num; $i++) {
    $email = "student$i@test.com";
    $stmt1->bind_param("ss", $email, $password);
    $stmt1->execute();
    $accountId = $stmt1->insert_id;

    $year = rand(1,4);
    $course = ['BSIT','BSHM','BSCRIM'][array_rand(['BSIT','BSHM','BSCRIM'])];
    $stmt2->bind_param("ssssi", 
        "First$i", "M$i", "Last$i", $year, $course);
    $stmt2->execute();

    echo "Created $i<br>";
}
echo "Done! $num students created.";
?>