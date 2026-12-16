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
 * Abstractielaag voor de database.
 *
 * @phpstan-type ParamsType array{
 *     host: string,
 *     database: string,
 *     username: string,
 *     password: string,
 *     collation: string
 * }
 * @phpstan-type DBInsertUpdateResultType object{
 *     actie: "insert"|"update",
 *     veranderd: bool,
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
     * Geeft het Medoo database-object.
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
     * Geeft een Medoo-object in testmode. Deze genereert SQL-queries maar voert
     * deze niet uit en maakt geen verbinding met de database.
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
     * Geeft het onderliggende PDO-object.
     */
    public function getPDO(): \PDO
    {
        return ns($this->getDB()->pdo);
    }

    /**
     * Zet MySQLi autocommit uit.
     *
     * @throws \PDOException Als autocommit niet uitgezet kan worden.
     */
    public function beginTransaction(): void
    {
        if (!$this->getPDO()->beginTransaction()) {
            $this->throwExceptionDB();
        }
    }

    /**
     * Voer een commit uit.
     *
     * @throws \PDOException Als de commit is mislukt.
     */
    public function commit(): void
    {
        if (!$this->getPDO()->commit()) {
            $this->throwExceptionDB();
        }
    }

    /**
     * Geeft aan of er een open transaction is. Als autocommit aan staat is dit
     * niet zo.
     */
    public function inTransaction(): bool
    {
        return $this->getPDO()->inTransaction();
    }

    /**
     * Voert een MySQLi rollback uit.
     *
     * @throws \PDOException Als de rollback is mislukt.
     */
    public function rollback(): void
    {
        if (!$this->getPDO()->rollBack()) {
            $this->throwExceptionDB();
        }
    }

    /**
     * Zet speciale tekens om en voorkomt SQL injectie
     *
     * @param $str Waarde die omgezet moet worden
     *
     * @return string Omgezette string
     */
    public function escapeString(string $str): string
    {
        return $this->getDB()->quote($str);
    }

    /**
     * Voert een raw MySQL statement uit.
     *
     * @param $statement The raw SQL statement.
     * @param array<string, mixed> $map The array of input parameters value for
     * prepared statement.
     *
     * @throws \PDOException Als de query mislukt.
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
     * Geeft een querystring voor een SELECT-query.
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
     * Voert een selectquery uit.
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
     * Geef de eerste kolom van de eerste rij van het resultaat van een SQL-
     * query terug. Er wordt een SQLNoResultException gegeven als er geen resultaat
     * is.
     *
     * @param $table
     * @param $column
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     * @param $nullable Of het resultaat null kan zijn.
     *
     * @throws NullException Als het resultaat null is en $nullable is false.
     * return ($nullable is true ? ?mixed : mixed)
     * @throws \PDOException Als er geen verbinding kan worden gemaakt met de
     * database.
     * @throws SQLException Als de query mislukt.
     * @throws SQLNoResultException Als er geen resultaat is.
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
                'Geen resultaat bij query: "%s"',
                $this->getDB()->last(),
            ));
        }
        if ($res === null && !$nullable) {
            $last = $this->getDB()->last();
            throw new NullException(
                "respons null bij query \"{$last}\"",
            );
        }
        return $res;
    }

    /**
     * Geeft een iterator voor één kolom van het resultaat van een SQL query terug.
     *
     * @template T of 'int'|'string'|'bool'|'float'|'json'
     *
     * @param T $type Type van het resultaat.
     * @param $table
     * @param $column
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     *
     * @return DBIterator<T> Resultaat.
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
     * Geeft een entry van één enkele rij.
     *
     * @param $table
     * @param MedooColumnsType $columns
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     *
     * @return array<mixed> Lijst.
     *
     * @throws SQLNoResultException Als er geen resultaat is.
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
     * Maakt een select-query en geeft het PDOStatement terug zodat het
     * resultaat niet in het geheel in het geheugen wordt geladen.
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
     * Geeft het gehele resultaat van een query.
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
     * Geeft een lijst met objecten aan de hand van een query.
     * De query moet als resultaat een enkele rij met id's als resultaat geven
     * die overeenkomen met ID's van het gewenste objecttype.
     *
     * @template T of object
     *
     * @param class-string<T> $object_type Naam van de class.
     * @param $table
     * @param $column
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     * @param ...$args Eventuele extra parameters (na de eerste) voor de constructor van
     * de class.
     *
     * @return DBObjectIterator<T> Lijst.
     *
     * @throws NullException Als het resultaat null is en $nullable is false.
     * @throws \PDOException Als er geen verbinding kan worden gemaakt met de
     * database.
     * @throws SQLException Als de query mislukt.
     * @throws SQLNoResultException Als er geen resultaat is.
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
     * Geeft een object aan de hand van een query.
     * De query moet als resultaat een enkel resultaat met een waarde geven die
     * gebruikt wordt al de eerste parameter van de constructor van de opgegeven
     * class.
     *
     * @template T
     *
     * @param class-string<T> $object_type Naam van de class.
     * @param $table
     * @param $column
     * @param array<string, mixed> $where
     * @param array<string, mixed> $join
     * @param ...$args Eventuele extra parameters (na de eerste) voor de constructor van
     * de class.
     *
     * @return T Resultaat object.
     *
     * @throws NullException Als het resultaat null is en $nullable is false.
     * @throws \PDOException Als er geen verbinding kan worden gemaakt met de
     * database.
     * @throws SQLException Als de query mislukt.
     * @throws SQLNoResultException Als er geen resultaat is.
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
     * Geeft aan of een of meerdere databaserecords bestaan.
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
     * Zet een aantal velden in de database aan de hand van een associatieve
     * array. PHP types worden naar SQL omgezet. Strings worden ge-escaped.
     * Zie https://medoo.in/api/insert
     *
     * @param $table Naam van de tabel waarin de data moet worden geplaatst.
     * @param array<string, mixed> $values Associatieve array met in te voeren
     * data.
     *
     * @return int|string Het ID van de laatst ingevoegde rij.
     *
     * @throws SQLException Als er niets is toegevoegd na uitvoering van de
     * query.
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
                'Toevoegen van rij mislukt. Query: "%s"',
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
     * Voegt een entry toe of update een bestaande entry als de primary keys of
     * unieke velden van de invoer al bestaan in de database.
     * PHP types worden naar SQL omgezet. Strings worden ge-escaped.
     *
     * @param $table Naam van de tabel waarin de data moet worden geplaatst.
     * @param array<string, mixed> $values Associatieve array met in te voeren
     * data.
     *
     * @return int|string Het ID van de laatst ingevoegde rij.
     * @return DBInsertUpdateResultType Object met informatie over de uitgevoerde actie en het
     * resultaat.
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

        $aantal = $statement->rowCount();
        $respons = [
            'actie' => $aantal === 1 ? 'insert' : 'update',
            'veranderd' => $aantal > 0,
        ];
        $id = $this->getDB()->id();
        if ($aantal > 0 && isset($id)) {
            $respons['id'] = $id;
        }
        return (object)$respons;
    }

    /**
     * Verander een aantal velden in de database aan de hand van een
     * associatieve array. PHP types worden naar SQL omgezet. Strings worden ge-
     * escaped
     *
     * @param $table Naam van de tabel waar de data moet worden
     * aangepast.
     * @param array<string, mixed> $data Associatieve array met bij te werken
     * data.
     * @param array<string, mixed> $where Voorwaarden voor binnen het
     * WHERE-statement.
     *
     * @return int Aantal veranderde rijen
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
     * Genereert een foutmelding aan de hand van de foutinformatie uit PDO.
     *
     * @param $msg Foutinformatie.
     *
     * @throws SQLException
     */
    private function throwExceptionDB(?string $msg = null): never
    {
        [$sqlstate_code, $mysql_code, $info_msg] = $this->getPDO()->errorInfo();
        $error = $this->getDB()->error ?? $info_msg;

        $msg_delen = [];
        if ($msg !== null) {
            $msg_delen[] = $msg;
        }
        if ($error !== null && $error !== '') {
            $msg_delen[] = \sprintf('MySQL error: "%s"', $error);
        }
        if ($mysql_code !== null && $mysql_code > 0) {
            $msg_delen[] = \sprintf('Errornummer %d', $mysql_code);
        }
        if ($this->getDB()->last() !== null) {
            $msg_delen[] = \sprintf('Query: "%s"', $this->getDB()->last());
        }
        $e_msg = \implode('; ', $msg_delen);
        $this->throwException($e_msg, $mysql_code);
    }

    /**
     * Zet een PDO foutmelding om in een specifieke SQLException.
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
     * Genereert een specifieke foutmelding aan de hand van een tekst en code.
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
     * Sluit de database als die open is.
     * Nuttig voor continue processen om niet permanent de database te claimen.
     */
    public function close(): void
    {
        $this->db = null;
    }
}
