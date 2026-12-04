<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;

$root = dirname(__DIR__);
$host = 'mysql-8.4.local';
$dsn = "mysql:host=$host;port=3306;charset=utf8mb4";

$pdo = new PDO($dsn, 'root', getenv('MYSQL_ROOT_PASSWORD') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

// Проверяем готовую схему перед настройкой прав приложения
$tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = 'unimarket' AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
$requiredTables = ['users', 'wallets', 'materials', 'purchases', 'files', 'favorites', 'point_entries'];
if (array_diff($requiredTables, $tables)) {
    fwrite(STDERR, "Создай базу unimarket и импортируй в неё database/schema.sql.\n");
    exit(1);
}

if (!$pdo->query("SHOW COLUMNS FROM unimarket.users LIKE 'contact'")->fetchColumn()
    || $pdo->query("SHOW COLUMNS FROM unimarket.wallets LIKE 'reserved'")->fetchColumn()) {
    fwrite(STDERR, "В базе unimarket старая схема. Для переноса данных нужна отдельная миграция.\n");
    exit(1);
}

// Сохраняем пароль приложения при повторном запуске. При первом создаём случайный пароль.
$configDir = $root . '/config';
if (!is_dir($configDir) && !mkdir($configDir)) {
    exit(1);
}
$path = $configDir . '/local.php';
$config = is_file($path) ? require $path : ['user' => 'unimarket', 'password' => bin2hex(random_bytes(24))];
$config['dsn'] = "mysql:host=$host;port=3306;dbname=unimarket;charset=utf8mb4";

$password = $pdo->quote($config['password']);
// Создаём учётную запись приложения, выставляем пароль из конфига и выдаём права на работу с данными
$pdo->exec("CREATE USER IF NOT EXISTS 'unimarket'@'%' IDENTIFIED BY $password");
$pdo->exec("ALTER USER 'unimarket'@'%' IDENTIFIED BY $password");
$pdo->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON unimarket.* TO 'unimarket'@'%'");
if (file_put_contents($path, "<?php\n// Локальные реквизиты; не публиковать.\nreturn " . var_export($config, true) . ";\n") === false) {
    exit(1);
}
echo "Доступ приложения к базе unimarket настроен.\n";