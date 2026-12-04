<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

$mode = $argv[1] ?? '';
if ($argc !== 2 || !in_array($mode, ['create', 'clear'], true)) {
    echo "php scripts/seed.php create — создать демо-данные.\n",
        "php scripts/seed.php clear — удалить демо-данные.\n",
        "При удалении демо-материалов исчезают и связанные с ними покупки.\n";
    exit($argc === 1 ? 0 : 1);
}

require __DIR__ . '/../backend/bootstrap.php';

const DEMO_PASSWORD = 'demo12345';

const NAMES = [['Анна', 'Кузнецова'], ['Михаил', 'Соколов'], ['Дарья', 'Морозова'], ['Илья', 'Павлов'],
    ['Елена', 'Титова'], ['Максим', 'Орлов'], ['Алина', 'Беляева'], ['Денис', 'Романов']];

const TOPICS = [
    'Математика' => ['Линейная алгебра', 'Математический анализ', 'Дискретная математика', 'Теория вероятностей', 'Дифференциальные уравнения', 'Аналитическая геометрия'],
    'Информатика' => ['Алгоритмы и структуры данных', 'Базы данных и SQL', 'Компьютерные сети', 'Операционные системы', 'Веб-разработка', 'Python для начинающих'],
    'Физика' => ['Механика', 'Электричество и магнетизм', 'Термодинамика', 'Оптика', 'Квантовая физика', 'Физика колебаний'],
    'Экономика' => ['Микроэкономика', 'Макроэкономика', 'Финансы и кредит', 'Бухгалтерский учёт', 'Маркетинг', 'Статистика'],
    'Право' => ['Теория государства и права', 'Конституционное право', 'Гражданское право', 'Уголовное право', 'Трудовое право', 'Римское право'],
    'Английский язык' => ['Грамматика B1–B2', 'Деловая лексика', 'Времена глаголов', 'Подготовка к IELTS', 'Фразовые глаголы', 'Академическое письмо'],
    'История' => ['История России XIX века', 'Древний мир', 'Средние века', 'Новейшая история', 'Историография', 'Культура и общество'],
    'Химия' => ['Органическая химия', 'Неорганическая химия', 'Физическая химия', 'Аналитическая химия', 'Биохимия', 'Химическая кинетика'],
];

const KINDS = [
    'notes' => ['конспект лекций', [
        'Главное из лекций в коротких пунктах: определения, примеры и схемы.',
        'Записывал на каждой лекции, потом сверил с учебником. Подойдёт, чтобы быстро повторить перед зачётом.',
        'Аккуратный конспект по всему семестру, с примерами из практики и выделенными терминами.',
    ]],
    'solutions' => ['задачи с решениями', [
        'Разобранные задачи с пошаговыми решениями и ответами.',
        'Типовые задачи из контрольных прошлых лет: у каждой решение и короткое пояснение, как до него дойти.',
        'Подборка задач разной сложности, от простых до тех, что попадаются на экзамене.',
    ]],
    'cheatsheet' => ['шпаргалка', [
        'Формулы и определения на нескольких страницах, только то, что спрашивают.',
        'Одна сжатая страница на экзамен: ключевые формулы, исключения и частые ошибки.',
        'Краткая выжимка курса, удобно распечатать и держать под рукой при подготовке.',
    ]],
];

const PRICES = [0, 0, 0, 30, 40, 50, 60, 80, 90, 120, 150, 180];

$db = db();
$auth = new AuthHandler($db);

$demoIds = $db->query("SELECT id FROM users WHERE login REGEXP '^demo(0[1-9]|10)$'")->fetchAll(PDO::FETCH_COLUMN);
if ($mode === 'clear') {
    foreach ($demoIds as $id) {
        $auth->delete((int) $id);
    }
    exit("Демо-пользователи и их материалы удалены.\n");
}
if ($demoIds) {
    exit("Демо-данные уже есть. Для пересоздания сначала выполни php scripts/seed.php clear.\n");
}

$market = new Market($db);
$users = [];
for ($i = 0; $i < 10; $i++) {
    [$first, $last] = NAMES[$i] ?? [null, null];
    $login = sprintf('demo%02d', $i + 1);
    $users[] = $auth->register($login, DEMO_PASSWORD, [
        'first_name' => $first, 'last_name' => $last, 'email' => null, 'course' => random_int(1, 4), 'contact' => "Telegram: @$login",
    ]);
}

$topics = [];
foreach (TOPICS as $subject => $list) {
    foreach ($list as $topic) {
        $topics[] = [$subject, $topic];
    }
}
$topics = [...$topics, ...array_map(fn() => $topics[array_rand($topics)], [1, 2])];
shuffle($topics);

foreach ($topics as $i => [$subject, $topic]) {
    $type = array_rand(KINDS);
    [$suffix, $descriptions] = KINDS[$type];
    $description = $descriptions[array_rand($descriptions)];
    $title = "$topic: $suffix";

    $tmp = tempnam(sys_get_temp_dir(), 'seed');
    $text = "# $title\n\nПредмет: $subject.\n\n$description\n";
    file_put_contents($tmp, $text);
    $file = ['name' => "$topic.md", 'tmp' => $tmp, 'size' => strlen($text), 'mime' => 'text/markdown'];

    $id = $market->create($users[$i % 10], [$title, $description, $subject, $type, random_int(1, 4), PRICES[array_rand(PRICES)]], [$file]);
    $created[] = $id;
    // Даты публикации раскидываем по последним 30 дням.
    $db->prepare('UPDATE materials SET created_at = NOW() - INTERVAL ? MINUTE WHERE id = ?')->execute([random_int(60, 30 * 24 * 60), $id]);
}

// По три попытки покупки на пользователя. Успешные покупки иногда получают оценку.
$deals = new Deals($db);
foreach ($users as $buyer) {
    foreach (array_rand($created, 3) as $key) {
        try {
            $purchaseId = $deals->buy($buyer, $created[$key]);
            if (random_int(0, 2) > 0) {
                $deals->rate($buyer, $purchaseId, random_int(3, 5));
            }
        } catch (ApiError) {
        }
    }
}

echo "Готово: 10 пользователей, 50 материалов. Логины demo01 … demo10, контакт «Telegram: @demo01», пароль — константа DEMO_PASSWORD в этом файле.\n";