<?php
declare(strict_types=1);
require __DIR__ . '/support.php';

$dashboard = json_decode(file_get_contents(BASE_PATH . '/grafana/dashboards/events.json'), true, flags: JSON_THROW_ON_ERROR);
$panels = $dashboard['panels'];
$types = array_column($panels, 'type');
expect('Панель включает столбчатый и линейный графики, круговую диаграмму и таблицу',
    array_diff(['barchart', 'timeseries', 'piechart', 'table'], $types) === []);

$url = rtrim(getenv('GRAFANA_URL') ?: 'http://grafana:3000', '/');
foreach ($panels as $panel) {
    foreach ($panel['targets'] ?? [] as $query) {
        expect('Период и источник — ' . $panel['title'],
            $query['datasource']['uid'] === 'clickhouse-events'
            && str_contains($query['rawSql'], '$__timeFilter(occurred_at)'));
        $body = [
            'queries' => [$query + ['intervalMs' => 3600000, 'maxDataPoints' => 500]],
            'from' => 'now-30d',
            'to' => 'now',
        ];
        $ch = curl_init($url . '/api/ds/query');
        curl_setopt_array($ch, [
            CURLOPT_USERPWD => 'admin:admin', CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_THROW_ON_ERROR),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        ]);
        $out = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $result = json_decode((string) $out, true)['results'][$query['refId']] ?? [];
        expect('Grafana получила данные — ' . $panel['title'],
            $status === 200 && !isset($result['error']) && !empty($result['frames'][0]['data']['values'][0]));
    }
}
