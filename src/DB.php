<?php

declare(strict_types=1);

namespace gldstdlib;

use gldstdlib\exception\NullException;
use gldstdlib\exception\SQLDataTooLongException;
use gldstdlib\exception\SQLDupEntryException;
use gldstdlib\exception\SQLException;
use gldstdlib\exception\SQLLockDeadlockException;
use gldstdlib\exception\SQLNoDefaultForFieldException;
use gldstdlib\exception\SQLNoResultException;
use gldstdlib\exception\SQLServerGoneException;
use Medoo\Medoo;

/**
 * Database abstraction layer.
 *
 * @phpstan-type ParamsType array{
 *     host: string,
 *     database: string,
 *     username: string,
 *     password: string,
 *     collation: string
 * }
 * @phpstan-type DBInsertUpdateResultType object{
 *     action: "insert"|"update",
 *     changed: bool,
 *     id?: int|string
 * }
 * @phpstan-type MedooColumnsType string|\Medoo\Raw|array<int|string, string|\Medoo\Raw|array<int|string, mixed>>
 */
class DB
{
    public const ER_DUP_ENTRY = 1062;
    public const ER_LOCK_DEADLOCK = 1213;
    public const ER_NO_DEFAULT_FOR_FIELD = 1364;
    public const ER_DATA_TOO_LONG = 1406;
    public const CR_SERVER_GONE_ERROR = 2006;
    public const CR_SERVER_LOST = 2013;
    public const ER_USER_LOCK_DEADLOCK = 3058;

    /** @var ParamsType */
    private array $params;
    private ?Medoo $db;

    /**
     * @param ParamsType $params
     */
    public function __construct(
        array $params,
    ) {
        $this->params = $params;
    }

    /**
     * Returns the Medoo database object.
     *
     * @throws \PDOException
     */
    public function getDB(): Medoo
    {
        return $this->db ??= new Medoo([
            'type' => 'mariadb',
            'error' => \PDO::ERRMODE_EXCEPTION,
            ...$this->params,
        ]);
    }

    /**
     * Returns a Medoo object in test mode. It generates SQL queries but does
     * not execute them or connect to the database.
     */
    protected function getDummyDB(): Medoo
    {
        return new Medoo([
            'type' => 'mariadb',
            'error' => \PDO::ERRMODE_EXCEPTION,
            'testMode' => true,
            ...$this->params,
        ]);
    }

    /**
     * Returns the underlying PDO object.
     */
    public function getPDO(): \PDO
    {
        return ns($this->getDB()->pdo);
    }

    /**
     * Disables MySQLi autocommit.
     *
     * @throws \PDOException If autocommit cannot be disabled.
     */
    public function beginTransaction(): void
    {
        if (!$this->getPDO()->beginTransaction()) {
            $this->throwExceptionDB();
        }
    }

    /**
     * Executes a commit.
     *
     * @throws \PDOException If the commit fails.
     */
    public function commit(): void
    {
        if (!$this->getPDO()->commit()) {
            $this->throwExceptionDB();
        }
    }

    /**
     * Returns whether there is an open transaction. This is false when
     * autocommit is enabled.
     */
    public function inTransaction(): bool
    {
        return $this->getPDO()->inTransaction();
    }

    /**
     * Executes a MySQLi rollback.
     *
     * @throws \PDOException If the rollback fails.
     */
    public function rollback(): void
    {
        if (!$this->getPDO()->rollBack()) {
            $this->throwExceptionDB();
        }
    }

    /**
     * Escapes special characters and prevents SQL injection.
     *
     * @param $str Value to be escaped
     *
     * @return string Escaped string
     */
    public function escapeString(string $str): string
    {
        return $this->getDB()->quote($str);
    }

    /**
     * Executes a raw MySQL statement.
     *
     * @param $statement The raw SQL statement.
     * @param array<string, mixed> $map The array of input parameters value for
     * prepared statement.
     *
     * @throws \PDOException If the query fails.
     */
    public function query(string $statement, array $map = []): \PDOStatement
    {
        $res = $this->getDB()->query($statement, $map);
        if ($res === null) {
            $this->throwExceptionDB();
        }
        return $res;
    }

    /**
     * Returns a query string for a SELECT query.
     *
     * @param $table
     * @param MedooColumnsType $columns
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     *
     * @return string Query.
     */
    private function getSelectQuery(
        string $table,
        string|array|\Medoo\Raw $columns,
        array $where = [],
        array $join = [],
    ): string {
        $dummy_db = $this->getDummyDB();
        if (\count($where) + \count($join) === 0) {
            // @phpstan-ignore-next-line
            $dummy_db->select($table, $columns);
        } elseif (\count($join) === 0) {
            // @phpstan-ignore-next-line
            $dummy_db->select($table, $columns, $where);
        } else {
            // @phpstan-ignore-next-line
            $dummy_db->select($table, $join, $columns, $where);
        }
        return ns($dummy_db->queryString);
    }

    /**
     * Executes a SELECT query.
     *
     * @param $table
     * @param MedooColumnsType $columns
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     *
     * @return array<array<mixed>>
     */
    private function executeSelectQuery(
        string $table,
        string|array|\Medoo\Raw $columns,
        array $where = [],
        array $join = [],
    ): array {
        if (\count($where) + \count($join) === 0) {
            // @phpstan-ignore-next-line
            $res = $this->getDB()->select($table, $columns);
        } elseif (\count($join) === 0) {
            // @phpstan-ignore-next-line
            $res = $this->getDB()->select($table, $columns, $where);
        } else {
            // @phpstan-ignore-next-line
            $res = $this->getDB()->select($table, $join, $columns, $where);
        }
        /** @var ?array<array<mixed>> $res */
        if ($res === null) {
            $this->throwExceptionDB();
        }
        return $res;
    }

    /**
     * Returns the first column of the first row returned by a SQL query.
     * Throws an SQLNoResultException if no result is found.
     *
     * @param $table
     * @param $column
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     * @param $nullable Whether the result can be null.
     *
     * @throws NullException If the result is null and $nullable is false.
     * return ($nullable is true ? ?mixed : mixed)
     * @throws \PDOException If a connection to the database cannot be established.
     * @throws SQLException If the query fails.
     * @throws SQLNoResultException If no result is found.
     */
    public function selectSingle(
        string $table,
        string|\Medoo\Raw $column,
        array $where,
        array $join = [],
        bool $nullable = true,
    ): mixed {
        if (\count($join) === 0) {
            // @phpstan-ignore-next-line
            $res = $this->getDB()->get($table, null, $column, $where);
        } else {
            // @phpstan-ignore-next-line
            $res = $this->getDB()->get($table, $join, $column, $where);
        }
        if ($res === null && !$this->has($table, $where, $join)) {
            throw new SQLNoResultException(\sprintf(
                'No result for query: "%s"',
                $this->getDB()->last(),
            ));
        }
        if ($res === null && !$nullable) {
            $last = $this->getDB()->last();
            throw new NullException(
                "Null response for query \"{$last}\"",
            );
        }
        return $res;
    }

    /**
     * Returns an iterator for one column of the result of a SQL query.
     *
     * @template T of 'int'|'string'|'bool'|'float'|'json'
     *
     * @param T $type Result type.
     * @param $table
     * @param $column
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     *
     * @return DBIterator<T> Result.
     */
    public function selectColumn(
        string $type,
        string $table,
        string|\Medoo\Raw $column,
        array $where = [],
        array $join = [],
    ): DBIterator {
        $querystring = $this->getSelectQuery($table, $column, $where, $join);

        $statement = $this->getDB()->query($querystring);

        if ($statement === null) {
            $this->throwExceptionDB();
        }
        return new DBIterator($type, $statement);
    }

    /**
     * Returns an entry for a single row.
     *
     * @param $table
     * @param MedooColumnsType $columns
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     *
     * @return array<mixed> List.
     *
     * @throws SQLNoResultException If no result is found.
     */
    public function selectRow(
        string $table,
        array|string|\Medoo\Raw $columns,
        array $where = [],
        array $join = [],
    ): array {
        $res = $this->executeSelectQuery($table, $columns, $where, $join);
        if (\count($res) === 0) {
            throw new SQLNoResultException();
        }
        return $res[0];
    }

    /**
     * Creates a SELECT query and returns the PDOStatement so that the result is
     * not loaded entirely into memory.
     *
     * @param $table
     * @param MedooColumnsType $columns
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     */
    public function selectPDO(
        string $table,
        string|array|\Medoo\Raw $columns,
        array $where = [],
        array $join = [],
    ): \PDOStatement {
        $querystring = $this->getSelectQuery($table, $columns, $where, $join);

        $statement = $this->getDB()->query($querystring);

        if ($statement === null) {
            $this->throwExceptionDB();
        }
        return $statement;
    }

    /**
     * Returns the complete result of a query.
     *
     * @param $table
     * @param MedooColumnsType $columns
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     *
     * @return array<mixed>
     */
    public function select(
        string $table,
        array|string|\Medoo\Raw $columns,
        array $where = [],
        array $join = [],
    ): array {
        return $this->executeSelectQuery($table, $columns, $where, $join);
    }

    /**
     * Returns a list of objects based on a query.
     * The query must return a single row containing IDs that correspond to IDs
     * of the requested object type.
     *
     * @template T of object
     *
     * @param class-string<T> $object_type Name of the class.
     * @param $table
     * @param $column
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     * @param ...$args Optional additional parameters (after the first) for the
     * class constructor.
     *
     * @return DBObjectIterator<T> List.
     *
     * @throws NullException If the result is null and $nullable is false.
     * @throws \PDOException If a connection to the database cannot be established.
     * @throws SQLException If the query fails.
     * @throws SQLNoResultException If no result is found.
     */
    public function selectObjects(
        $object_type,
        string $table,
        string|\Medoo\Raw $column,
        array $where = [],
        array $join = [],
        mixed ...$args,
    ): DBObjectIterator {
        $querystring = $this->getSelectQuery($table, $column, $where, $join);

        $statement = $this->getDB()->query($querystring);

        if ($statement === null) {
            $this->throwExceptionDB();
        }
        return new DBObjectIterator($object_type, $statement, ...$args);
    }

    /**
     * Returns an object based on a query.
     * The query must return a result containing a value that is used as the
     * first parameter of the constructor of the specified class.
     *
     * @template T
     *
     * @param class-string<T> $object_type Name of the class.
     * @param $table
     * @param $column
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     * @param ...$args Optional additional parameters (after the first) for the
     * class constructor.
     *
     * @return T Result object.
     *
     * @throws NullException If the result is null and $nullable is false.
     * @throws \PDOException If a connection to the database cannot be established.
     * @throws SQLException If the query fails.
     * @throws SQLNoResultException If no result is found.
     */
    public function selectObject(
        $object_type,
        string $table,
        string|\Medoo\Raw $column,
        array $where = [],
        array $join = [],
        mixed ...$args,
    ) {
        $id = $this->selectSingle($table, $column, $where, $join, false);
        return new $object_type($id, ...$args);
    }

    /**
     * Returns whether one or more database records exist.
     *
     * @param $table
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     */
    public function has(string $table, array $where, array $join = []): bool
    {
        if (\count($join) > 0) {
            return $this->getDB()->has($table, $join, $where);
        } else {
            return $this->getDB()->has($table, $where);
        }
    }

    /**
     * Sets a number of fields in the database using an associative array.
     * PHP types are converted to SQL types. Strings are escaped.
     * See https://medoo.in/api/insert
     *
     * @param $table Name of the table where the data should be inserted.
     * @param array<string, mixed> $values Associative array containing the data
     * to insert.
     *
     * @return int|string The ID of the most recently inserted row.
     *
     * @throws SQLException If nothing was added after executing the query.
     */
    public function insert(string $table, array $values): int|string
    {
        try {
            $statement = $this->getDB()->insert($table, $values);
        } catch (\PDOException $e) {
            $this->handlePDOException($e);
        }
        if ($statement === null) {
            $this->throwExceptionDB();
        }

        if ($statement->rowCount() === 0) {
            throw new SQLException(\sprintf(
                'Adding row failed. Query: "%s"',
                $this->getDB()->last(),
            ));
        }
        $id = $this->getDB()->id();
        if ($id === null) {
            throw new SQLException();
        }
        return $id;
    }

    /**
     * Adds an entry or updates an existing entry if the primary keys or unique
     * fields of the input already exist in the database.
     * PHP types are converted to SQL types. Strings are escaped.
     *
     * @param $table Name of the table where the data should be inserted.
     * @param array<string, mixed> $values Associative array containing the data
     * to insert.
     *
     * @return int|string The ID of the most recently inserted row.
     * @return DBInsertUpdateResultType Object containing information about the
     * executed action and the result.
     */
    public function insertUpdate(string $table, array $values): object
    {
        $dummy_db = $this->getDummyDB();
        $dummy_db->insert($table, $values);
        $insert_str = $dummy_db->queryString;
        $dummy_db->update($table, $values);
        $update_str = ns($dummy_db->queryString);
        $update_str = \explode(' SET ', $update_str, 2)[1];
        $query = "{$insert_str} ON DUPLICATE KEY UPDATE {$update_str};";

        $statement = $this->getDB()->query($query);

        if ($statement === null) {
            $this->throwExceptionDB();
        }

        $count = $statement->rowCount();
        $result = [
            'action' => $count === 1 ? 'insert' : 'update',
            'changed' => $count > 0,
        ];
        $id = $this->getDB()->id();
        if ($count > 0 && isset($id)) {
            $result['id'] = $id;
        }
        return (object)$result;
    }

    /**
     * Changes a number of fields in the database using an associative array.
     * PHP types are converted to SQL types. Strings are escaped.
     *
     * @param $table Name of the table where the data should be updated.
     * @param array<string, mixed> $data Associative array containing the data
     * to update.
     * @param array<string, mixed> $where Conditions for the WHERE statement.
     *
     * @return int Number of changed rows
     */
    public function update(
        string $table,
        array $data,
        array $where,
    ): int {
        $statement = $this->getDB()->update($table, $data, $where);
        if ($statement === null) {
            $this->throwExceptionDB();
        }
        return $statement->rowCount();
    }

    /**
     * Generates an error message from the PDO error information.
     *
     * @param $msg Error information.
     *
     * @throws SQLException
     */
    private function throwExceptionDB(?string $msg = null): never
    {
        [$sqlstate_code, $mysql_code, $info_msg] = $this->getPDO()->errorInfo();
        $error = $this->getDB()->error ?? $info_msg;

        $message_parts = [];
        if ($msg !== null) {
            $message_parts[] = $msg;
        }
        if ($error !== null && $error !== '') {
            $message_parts[] = \sprintf('MySQL error: "%s"', $error);
        }
        if ($mysql_code !== null && $mysql_code > 0) {
            $message_parts[] = \sprintf('Errornummer %d', $mysql_code);
        }
        if ($this->getDB()->last() !== null) {
            $message_parts[] = \sprintf('Query: "%s"', $this->getDB()->last());
        }
        $e_msg = \implode('; ', $message_parts);
        $this->throwException($e_msg, $mysql_code);
    }

    /**
     * Converts a PDO error message into a specific SQLException.
     */
    private function handlePDOException(\PDOException $e): never
    {
        if ($e->errorInfo === null) {
            $this->throwException();
        }
        [$sqlstate_code, $mysql_code, $msg] = $e->errorInfo;
        $this->throwException($msg, $mysql_code, $e);
    }

    /**
     * Generates a specific error message from a text and code.
     *
     * @param $msg
     * @param $errno
     *
     * @throws SQLException
     */
    private function throwException(
        string $msg = '',
        int $errno = 0,
        ?\Throwable $previous = null,
    ): never {
        switch ($errno) {
            case self::ER_DUP_ENTRY:
                throw new SQLDupEntryException($msg, $errno, $previous);
            case self::ER_LOCK_DEADLOCK:
                throw new SQLLockDeadlockException($msg, $errno, $previous);
            case self::ER_NO_DEFAULT_FOR_FIELD:
                throw new SQLNoDefaultForFieldException($msg, $errno, $previous);
            case self::ER_DATA_TOO_LONG:
                throw new SQLDataTooLongException($msg, $errno, $previous);
            case self::CR_SERVER_GONE_ERROR:
                $this->close();
                throw new SQLServerGoneException($msg, $errno, $previous);
            case self::CR_SERVER_LOST:
                $this->close();
                throw new SQLServerGoneException($msg, $errno, $previous);
            case self::ER_USER_LOCK_DEADLOCK:
                throw new SQLLockDeadlockException($msg, $errno, $previous);
            default:
                throw new SQLException($msg, $errno, $previous);
        }
    }

    /**
     * Closes the database if it is open.
     * Useful for long-running processes that should not claim the database permanently.
     */
    public function close(): void
    {
        $this->db = null;
    }
}
