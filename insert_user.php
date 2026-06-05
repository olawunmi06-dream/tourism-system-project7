<?php

require_once 'connect.php';


function generatePhoneNumber() {
    return '+' . rand(1, 9) . rand(100, 999) . rand(100, 999) . rand(1000, 9999);
}


$users = [
    [
        'first_name' => 'John',
        'last_name' => 'Doe',
        'email' => 'john.doe@example.com',
        'password' => password_hash('Password123', PASSWORD_DEFAULT),
        'phone' => generatePhoneNumber(),
        'role' => 'user'
    ],
    [
        'first_name' => 'Jane',
        'last_name' => 'Smith',
        'email' => 'jane.smith@example.com',
        'password' => password_hash('Password123', PASSWORD_DEFAULT),
        'phone' => generatePhoneNumber(),
        'role' => 'user'
    ],
    [
        'first_name' => 'Admin',
        'last_name' => 'User',
        'email' => 'admin@example.com',
        'password' => password_hash('AdminPass123', PASSWORD_DEFAULT),
        'phone' => generatePhoneNumber(),
        'role' => 'admin'
    ],
    [
        'first_name' => 'Travel',
        'last_name' => 'Agent',
        'email' => 'agent@example.com',
        'password' => password_hash('AgentPass123', PASSWORD_DEFAULT),
        'phone' => generatePhoneNumber(),
        'role' => 'agent'
    ],
    [
        'first_name' => 'Michael',
        'last_name' => 'Johnson',
        'email' => 'michael.johnson@example.com',
        'password' => password_hash('Password123', PASSWORD_DEFAULT),
        'phone' => generatePhoneNumber(),
        'role' => 'user'
    ],
    [
        'first_name' => 'Sarah',
        'last_name' => 'Williams',
        'email' => 'sarah.williams@example.com',
        'password' => password_hash('Password123', PASSWORD_DEFAULT),
        'phone' => generatePhoneNumber(),
        'role' => 'user'
    ],
    [
        'first_name' => 'David',
        'last_name' => 'Brown',
        'email' => 'david.brown@example.com',
        'password' => password_hash('Password123', PASSWORD_DEFAULT),
        'phone' => generatePhoneNumber(),
        'role' => 'user'
    ],
    [
        'first_name' => 'Emily',
        'last_name' => 'Jones',
        'email' => 'emily.jones@example.com',
        'password' => password_hash('Password123', PASSWORD_DEFAULT),
        'phone' => generatePhoneNumber(),
        'role' => 'user'
    ],
    [
        'first_name' => 'Robert',
        'last_name' => 'Wilson',
        'email' => 'robert.wilson@example.com',
        'password' => password_hash('Password123', PASSWORD_DEFAULT),
        'phone' => generatePhoneNumber(),
        'role' => 'user'
    ],
    [
        'first_name' => 'Jennifer',
        'last_name' => 'Taylor',
        'email' => 'jennifer.taylor@example.com',
        'password' => password_hash('Password123', PASSWORD_DEFAULT),
        'phone' => generatePhoneNumber(),
        'role' => 'user'
    ]
];

try {
    
    $conn->beginTransaction();
    

    $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, password, phone, role) VALUES (?, ?, ?, ?, ?, ?)");
    
    foreach ($users as $user) {
        $stmt->execute([
            $user['first_name'],
            $user['last_name'],
            $user['email'],
            $user['password'],
            $user['phone'],
            $user['role']
        ]);
        echo "Inserted user: {$user['first_name']} {$user['last_name']}<br>";
    }
    
    
    $conn->commit();
    
    echo "<p>Successfully inserted " . count($users) . " users.</p>";
} catch(PDOException $e) {
    
    $conn->rollBack();
    echo "Error: " . $e->getMessage();
}
?>