<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$user = App\Models\User::where('email', 'ibnu@example.com')->first();
if (!$user) {
    echo "NOT FOUND\n";
    exit(0);
}

echo json_encode([
    'id' => $user->id,
    'email' => $user->email,
    'role' => $user->role,
    'is_active' => $user->is_active,
    'password' => $user->password
], JSON_PRETTY_PRINT), PHP_EOL;
