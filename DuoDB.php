<?php
/*
DuoDB: Version 1.1.0
*/

declare(strict_types=1);

class DuoDB
{
    /*
    ======================
    = Editable variables =
    ======================
    */

    // The is the file runSQL will look for the database information from, making DuoDB a one-liner
    private static string $defaultIniFile = __DIR__ . '/duodb.ini';

    /*
    ==========================
    = Non-editable variables =
    ==========================
    */

    private static ?mysqli $conn = null;
    private static array $config = [];

    private static bool $inTxn = false;

    /*
    =================
    = Configuration =
    =================
    */

    public static function configure(string|array $inputConfig, string $section = 'duodb'): void
    {
        if (self::$inTxn) {
            throw new \RuntimeException("DuoDB (Configuration Error): You cannot alter your database configuration while in a transaction.");
        }

        if (is_string($inputConfig)) {
            if (!is_file($inputConfig)) {
                throw new \RuntimeException("DuoDB (Configuration Error): The file path to the ini file ('$inputConfig') does not exist.");
            }

            $parsedIni = parse_ini_file($inputConfig, true, INI_SCANNER_RAW);
            if ($parsedIni === false) {
                throw new \RuntimeException("DuoDB (Configuration Error): Failed to parse the ini file '$inputConfig'.");
            }

            $iniHasSections = array_filter($parsedIni, 'is_array') !== [];

            if ($iniHasSections) {
                if (!isset($parsedIni[$section]) || !is_array($parsedIni[$section])) {
                    throw new \RuntimeException("DuoDB (Configuration Error): Section '[$section]' was not found in '$inputConfig'.");
                }
                $config = $parsedIni[$section];
            } else {
                $config = $parsedIni;
            }
        } else {
            $config = $inputConfig;
        }

        $requiredKeys = ['host', 'username', 'password', 'database'];

        foreach ($requiredKeys as $key) {
            if (!isset($config[$key]) || ($config[$key] === '' && $key !== 'password')) {
                throw new \RuntimeException("DuoDB (Configuration Error): The input for '$key' is empty or null.");
            }
        }

        self::$config = [
            'host' => (string) $config['host'],
            'port' => (int) ($config['port'] ?? 3306),
            'username' => (string) $config['username'],
            'password' => (string) $config['password'],
            'database' => (string) $config['database']
        ];

        self::disconnect();
    }

    public static function updateDB(string $database): void
    {
        if (self::$inTxn) {
            throw new \RuntimeException("DuoDB (Update Database Error): You cannot change your database while in a transaction.");
        }

        if ($database === '') {
            throw new \RuntimeException("DuoDB (Update Database Error): Database name cannot be empty.");
        }

        if (self::$conn === null) {
            self::connect();
        }

        try {
            if (!self::$conn->select_db($database)) {
                throw new \RuntimeException("DuoDB (Update Database Error): Failed to select the database '$database'.");
            }
        } catch (\mysqli_sql_exception $e) {
            throw new \RuntimeException("DuoDB (Update Database Error): Failed to select the database '$database': " . $e->getMessage(), (int) $e->getCode(), $e);
        }

        self::$config['database'] = $database;
    }

    /*
    ==============
    = Connection =
    ==============
    */

    public static function connect(): void
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        if (self::$inTxn) {
            throw new \RuntimeException("DuoDB (Connect Error): You cannot reconnect to the database while in a transaction.");
        }

        if (empty(self::$config)) {
            self::configure(self::$defaultIniFile);
        }

        $dbHost = self::$config['host'] . ':' . self::$config['port'];
        $dbUser = self::$config['username'];
        $dbPass = self::$config['password'];
        $dbDatabase = self::$config['database'];

        $conn = new mysqli($dbHost, $dbUser, $dbPass, $dbDatabase);
        $conn->set_charset('utf8mb4');
        self::$conn = $conn;
    }

    public static function disconnect(): void
    {
        if (self::$inTxn) {
            throw new \RuntimeException("DuoDB (Disconnect Error): You cannot disconnect from the database while in a transaction.");
        }

        if (self::$conn instanceof \mysqli) {
            self::$conn->close();
        }
        self::$conn = null;
    }

    /*
    =======
    = SQL =
    =======
    */

    public static function runSQL(string $sql, string $dataType = '', array $data = []): array
    {
        $dataCount = count($data);
        $dataTypeCount = strlen($dataType);

        if ($dataTypeCount !== $dataCount) {
            throw new \RuntimeException("DuoDB (RunSQL Input Error): The amount of data types in the given string ('$dataType') does not equal the amount of data given in the array ($dataCount item(s)).");
        }

        for ($i = 0; $i < $dataTypeCount; $i++) {
            if (!in_array($dataType[$i], ['i', 'd', 's', 'b'], true)) {
                throw new \RuntimeException("DuoDB (RunSQL Input Error): Invalid bind type '{$dataType[$i]}' in '$dataType'.");
            }
        }

        $output = [
            'data' => [],
            'count' => 0,
            'affected_rows' => 0,
            'inserted_id' => null,
        ];

        $stmt = null;

        try {
            if (self::$conn === null) {
                self::connect();
            }

            $stmt = self::$conn->prepare($sql);

            if ($stmt->param_count !== $dataCount) {
                throw new \RuntimeException("DuoDB (RunSQL SQL Error): The number of SQL placeholders ({$stmt->param_count}) does not equal the amount of data given ({$dataCount}).");
            }

            if ($dataCount > 0) {
                $stmt->bind_param($dataType, ...array_values($data));
            }

            $stmt->execute();
            $result = $stmt->get_result();

            if ($result instanceof \mysqli_result) {
                $output['data'] = $result->fetch_all(MYSQLI_ASSOC);
                $output['count'] = count($output['data']);
            } else {
                $output['affected_rows'] = $stmt->affected_rows;
            }

            if ($stmt->insert_id > 0) {
                $output['inserted_id'] = $stmt->insert_id;
            }
        } catch (\mysqli_sql_exception $e) {
            throw new \RuntimeException("DuoDB (RunSQL Database Error): " . $e->getMessage(), (int) $e->getCode(), $e);
        } finally {
            if ($stmt instanceof \mysqli_stmt) {
                $stmt->close();
            }
        }

        return $output;
    }

    /*
    ================
    = Transactions =
    ================
    */

    public static function beginTxn(): void
    {
        if (self::$inTxn) {
            throw new \RuntimeException("DuoDB (Begin Transaction Error): A transaction is already in progress, you cannot start another one.");
        }

        if (self::$conn === null) {
            self::connect();
        }

        try {
            self::$conn->begin_transaction();
            self::$inTxn = true;
        } catch (\mysqli_sql_exception $e) {
            throw new \RuntimeException(
                "DuoDB (Transaction Database Error): Failed to start transaction: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    public static function commitTxn(): void
    {
        if (self::$conn === null) {
            throw new \RuntimeException("DuoDB (Commit Transaction Error): Cannot commit because no database connection is active.");
        }

        if (!self::$inTxn) {
            throw new \RuntimeException("DuoDB (Commit Transaction Error): Cannot commit because no transaction is active.");
        }

        try {
            self::$conn->commit();
            self::$inTxn = false;
        } catch (\mysqli_sql_exception $e) {
            throw new \RuntimeException(
                "DuoDB (Transaction Database Error): Failed to commit transaction: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    public static function rollBackTxn(): void
    {
        if (self::$conn === null) {
            throw new \RuntimeException("DuoDB (Roll Back Transaction Error): Cannot roll back because no database connection is active.");
        }

        if (!self::$inTxn) {
            throw new \RuntimeException("DuoDB (Roll Back Transaction Error): Cannot roll back because no transaction is active.");
        }

        try {
            self::$conn->rollback();
        } catch (\mysqli_sql_exception $e) {
            throw new \RuntimeException(
                "DuoDB (Transaction Database Error): Failed to roll back transaction: " . $e->getCode() . " " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        } finally {
            self::$inTxn = false;
        }
    }

    public static function transaction(callable $callback): mixed
    {
        try {
            self::beginTxn();
            $result = $callback();
            self::commitTxn();
        } catch (\Throwable $e) {
            if (self::$inTxn) {
                try {
                    self::rollBackTxn();
                } catch (\Throwable) {
                    // Keep the original failure as the primary exception.
                }
            }
            throw $e;
        }
        return $result;
    }
}
