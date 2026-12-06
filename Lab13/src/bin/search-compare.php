<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\Search;
use App\Models\EquipmentRepository;

$options = getopt('', ['n::']);
$n = max(3, (int) ($options['n'] ?? 20));

$scenarios = [
    ['ноутбуки', 'другая форма слова «ноутбук»'],
    ['ноутбкуи', 'опечатка'],
    ['Dell монитор', 'слова в другом порядке'],
    ['компьютеры', 'поиск по названию категории'],
    ['сотрудника', 'слово только в описании'],
    ['Ноутбук HP', 'точное совпадение названия'],
    ['планетарий', 'слово отсутствует в базе'],
];

$bigScenarios = [
    ['принтер',                         'частое слово в названии (примерно у каждой восьмой записи)'],
    ['цветной принтер',             'два слова: ILIKE находит их только подряд, OpenSearch — любое из слов'],
    ['цветные принтеры',            'те же слова в другой форме (ILIKE не найдёт ничего)'],
    ['лазерный принтер для бухгалтерии', 'длинная фраза из названия'],
    ['картридж',                     'слово только из описания'],
    ['Альфа',                        'слово только из названия категории'],
];

if (!Search::ping()) {
    echo "OpenSearch не отвечает. Проверьте: php bin/search-check.php\n";
    exit(1);
}
$total = (int) App\Core\Database::connection()->query('SELECT COUNT(*) FROM equipment')->fetchColumn();
if ($total >= 10000) {
    $scenarios = $bigScenarios;
}
echo "Оборудования в базе: $total. Запросов на сценарий: $n.\n";
if ($total < 10000) {
    echo "(Записей мало: время почти одинаково, смотрите на то, ЧТО находит каждый способ. Для сравнения скорости: php bin/load-searchdata.php 100000 и php bin/reindex.php)\n";
}
echo "\n| Запрос | Что проверяем | PostgreSQL: найдено | PostgreSQL, мс (медиана) | OpenSearch: найдено | OpenSearch, мс (медиана) | Лучший результат OpenSearch |\n";
echo "|--------|---------------|--------------------:|---------------:|--------------------:|---------------:|-----------------------------|\n";

$median = function (array $values): float {
    sort($values);
    $middle = intdiv(count($values), 2);
    return count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
};

$equipment = new EquipmentRepository();
foreach ($scenarios as [$q, $what]) {
    try {
        $equipment->list('', null, $q, '', 10, 0);
        Search::search($q);

        $timesPg = $timesOs = [];
        for ($i = 0; $i < $n; $i++) {
            $t = hrtime(true);
            $pg = $equipment->list('', null, $q, '', 10, 0);
            $timesPg[] = (hrtime(true) - $t) / 1e6;

            $t = hrtime(true);
            $os = Search::search($q);
            $timesOs[] = (hrtime(true) - $t) / 1e6;
        }
    } catch (Throwable $e) {
        printf("| %s | %s | — | — | — | — | ошибка: %s |\n", $q, $what, $e->getMessage());
        continue;
    }
    $best = $os['results'][0]['title'] ?? '—';
    printf("| %s | %s | %d | %.1f | %d | %.1f | %s |\n", $q, $what, $pg['total'], $median($timesPg), $os['total'], $median($timesOs),
        mb_strlen($best) > 45 ? mb_substr($best, 0, 42) . '...' : $best);
}
