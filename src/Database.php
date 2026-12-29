<?php

declare(strict_types=1);

final class Database
{
    private static ?PDO $instance = null;

    public static function connect(array $dbConfig, string $timezone): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $dbConfig['host'],
            $dbConfig['port'],
            $dbConfig['name']
        );

        $pdo = new PDO($dsn, $dbConfig['user'], $dbConfig['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $tz = new DateTimeZone($timezone);
        $offsetSeconds = $tz->getOffset(new DateTimeImmutable('now', $tz));
        $sign = $offsetSeconds >= 0 ? '+' : '-';
        $absSeconds = abs($offsetSeconds);
        $offset = sprintf('%s%02d:%02d', $sign, intdiv($absSeconds, 3600), intdiv($absSeconds % 3600, 60));
        $pdo->exec("SET time_zone = '" . $offset . "'");

        self::$instance = $pdo;

        return $pdo;
    }
}
