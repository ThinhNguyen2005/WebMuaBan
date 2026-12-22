<?php
function logCsvCell(mixed $value): string
{
    $text = (string)$value;
    if (preg_match('/^[=+@\-\t\r]/u', $text)) $text = "'" . $text;
    return $text;
}
function streamAdminLogCsv(array $rows, string $filename): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9_-]/i', '-', $filename) . '.csv"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'wb'); fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $row) fputcsv($out, array_map('logCsvCell', $row));
    fclose($out); exit;
}
