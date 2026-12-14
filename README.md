# DuoDB

A single-call PHP 8.0+ MySQLi database controller.

## Example Code

```php
<?php

require_once 'DuoDB.php';

// Optional: auto-loads duodb.ini if omitted, or pass an array/path explicitly
DuoDB::configure(__DIR__ . '/duodb.ini');
// or
DuoDB::configure([
  'host' => '127.0.0.1',
  'port' => 3306,
  'username' => 'johndoe',
  'password' => 'test123',
  'database' => 'production_db'
]);

// Read a row and print the users id
$users = DuoDB::runSQL("SELECT id, username FROM users WHERE active = ?", "i", [1]);
echo $users['data'][0]['id'];

// Switch the database on the active connection
DuoDB::updateDB('analytics_db');

// Run a transaction
$receiptId = DuoDB::transaction(function () {
    DuoDB::runSQL("UPDATE wallets SET balance = balance - ? WHERE user_id = ?", "di", [25.00, 7]);
    $res = DuoDB::runSQL("INSERT INTO receipts (user_id, total) VALUES (?, ?)", "id", [7, 25.00]);

    return $res['inserted_id'];
});
?>
```

> [!WARNING]
> PHP 8.0+ is required.

## Installation

### Composer

> [!NOTE]
> Composer may not work just yet. The package has not been submitted or tagged on Packagist yet

```bash
composer require duonet-work/duodb
```

### Single File

Download or clone the `DuoDB.php` file, and if you would like, the example ini file as well.

> [!CAUTION]
> The location of your ini file **SHOULD NOT** be in your web root. Leaving the ini file in your web root exposes your database secrets. The `$defaultIniFile` allows a complete file path, so feel free to put your ini file anywhere else that is not publicly exposed.

```php
<?php
require_once 'DuoDB.php';
?>
```

## SQL

### runSQL

Run the given SQL command with the given data types and data.

> [!NOTE]
> This code can be run on its own without requiring `connect()` or `configure()`.
>
> To do so, your database information, in `duodb.ini`, must be found on the same file path as where the `DuoDB.php` class file is located. Look at the example `duodb.example.ini` for how the file should be setup.

#### Code Snippet

```php
<?php
DuoDB::runSQL($sql, $dataType, $data);
?>
```

#### Input

| Variable  | Type   | Default | Required | Description                                                                                                                                                                           |
| :-------- | :----- | :------ | :------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| $sql      | string | _none_  | yes      | The SQL command you want to run.                                                                                                                                                      |
| $dataType | string | ''      | no       | The variable types for mysqli_bind_param(). More info from PHP's website [here](https://www.php.net/manual/en/mysqli-stmt.bind-param.php#refsect1-mysqli-stmt.bind-param-parameters). |
| $data     | array  | []      | no       | The data to bind to the SQL command.                                                                                                                                                  |

#### Outputs

_On error, a RuntimeException will occur with detailed error information._

| Array Key     | Type       | Description                                                                             |
| :------------ | :--------- | :-------------------------------------------------------------------------------------- |
| affected_rows | int        | Returns the number of rows affected by a `UPDATE` or `DELETE` SQL command.              |
| count         | int        | Returns the number of rows returned by the SQL command.                                 |
| data          | array      | Returns the data, if any, requested by a `SELECT` SQL command.                          |
| inserted_id   | int / null | Returns the last inserted id if an `INSERT` SQL command was executed, otherwise `null`. |

## Configuration

### configure

Update or set the configuration for your MySQLi connection.

#### Code Snippet

```php
<?php
DuoDB::configure($inputConfig, $section);
?>
```

#### Input

| Variable     | Type           | Default | Required | Description                                                                                                                                                            |
| :----------- | :------------- | :------ | :------- | :--------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| $inputConfig | string / array | _none_  | yes      | The new configuration you want to connect to your database with. This can either be in an array with the format shown below, or an ini file in the format shown below. |
| $section     | string         | 'duodb' | no       | The section from the ini file where PHP needs to look for your database info.                                                                                          |

#### Outputs

_On error, a RuntimeException will occur with detailed error information. Otherwise, this function has no outputs._

#### $inputConfig Array Format

```php
<?php
$inputConfig = [
    'host' => '127.0.0.1',
    'port' => 3306, # Not required, defaults to 3306.
    'username' => 'johndoe',
    'password' => '', # Required, but can be left blank.
    'database' => 'production_db'
];
?>
```

#### $inputConfig ini Format

```ini
[duodb]
host = 127.0.0.1
# Port is not required, defaults to 3306.
port = 3306
username = johndoe
# Password is required, but can be left blank
password = ""
database = production_db

```

### updateDB

Update the database on the active connection.

```php
<?php
DuoDB::updateDB($database);
?>
```

#### Input

| Variable  | Type   | Default | Required | Description                                   |
| :-------- | :----- | :------ | :------- | :-------------------------------------------- |
| $database | string | _none_  | yes      | The name of the database you want to swap to. |

#### Outputs

_On error, a RuntimeException will occur with detailed error information. Otherwise, this function has no outputs._

## Connection

### connect

```php
<?php
DuoDB::connect();
?>
```

Connect to the database with the given configuration.

> [!IMPORTANT]
> If `configure()` was not ran before `connect()`, your database information will be pulled from the ini file at the location specified in the variable `$defaultIniFile` at the top of the `DuoDB.php` class file.
>
> Please see the warning under the single-file installation method about ini files.

#### Input

_This function has no inputs._

#### Outputs

_On error, a RuntimeException will occur with detailed error information. Otherwise, this function has no outputs._

### disconnect

Disconnect from the database.

```php
<?php
DuoDB::disconnect();
?>
```

#### Input

_This function has no inputs._

#### Outputs

_On error, a RuntimeException will occur with detailed error information. Otherwise, this function has no outputs._

## Transactions

> [!WARNING]
> During a transaction, you cannot call the `configure()`, `updateDB()`, `connect()`, `disconnect()`, or `beginTxn()`.

### beginTxn

Begin a MySQLi transaction.

```php
<?php
DuoDB::beginTxn();
?>
```

#### Input

_This function has no inputs._

#### Outputs

_On error, a RuntimeException will occur with detailed error information. Otherwise, this function has no outputs._

### commitTxn

Commit a MySQLi transaction.

```php
<?php
DuoDB::commitTxn();
?>
```

#### Input

_This function has no inputs._

#### Outputs

_On error, a RuntimeException will occur with detailed error information. Otherwise, this function has no outputs._

### rollBackTxn

Rollback a MySQLi transaction.

```php
<?php
DuoDB::rollBackTxn();
?>
```

#### Input

_This function has no inputs._

#### Outputs

_On error, a RuntimeException will occur with detailed error information. Otherwise, this function has no outputs._

### transaction

Complete an entire MySQLi transaction automatically.

```php
<?php
$receiptId = DuoDB::transaction(function () {
    DuoDB::runSQL("UPDATE wallets SET balance = balance - ? WHERE user_id = ?", "di", [25.00, 7]);
    $res = DuoDB::runSQL("INSERT INTO receipts (user_id, total) VALUES (?, ?)", "id", [7, 25.00]);

    return $res['inserted_id'];
});
?>
```

#### Input

| Variable  | Type     | Default | Required | Description                                      |
| :-------- | :------- | :------ | :------- | :----------------------------------------------- |
| $callback | callable | _none_  | yes      | The function you want to run with a transaction. |

#### Outputs

_On error, a RuntimeException will occur with detailed error information. Otherwise, this function returns the output from the callable._
