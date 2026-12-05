<?php

namespace Tests\Feature;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Opt-in MySQL/InnoDB lock acceptance. Uses a uniquely named disposable
 * table in an explicitly authorized local testing database, never existing ERP tables.
 */
final class BookingMySqlConcurrencyTest extends TestCase
{
    public function test_project_lock_serializes_competing_booking_writes(): void
    {
        $dsn=getenv('BOOKING_TEST_MYSQL_DSN');
        if (!$dsn) self::markTestSkipped('Set BOOKING_TEST_MYSQL_DSN for the authorized local MySQL test database.');
        self::assertStringStartsWith('mysql:',$dsn);
        self::assertSame('1',getenv('BOOKING_TEST_MYSQL_ALLOW_EXISTING'),'Explicitly authorize the existing local test database.');
        self::assertMatchesRegularExpression('/(?:^mysql:|;)host=(?:127\.0\.0\.1|localhost)(?:;|$)/i',$dsn,'Only local MySQL connections are allowed.');
        $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
        $a=new PDO($dsn,getenv('BOOKING_TEST_MYSQL_USER')?:'',getenv('BOOKING_TEST_MYSQL_PASSWORD')?:'',$options);
        $b=new PDO($dsn,getenv('BOOKING_TEST_MYSQL_USER')?:'',getenv('BOOKING_TEST_MYSQL_PASSWORD')?:'',$options);
        $database=(string)$a->query('SELECT DATABASE()')->fetchColumn();
        self::assertNotSame('',$database,'A local test database must be selected.');
        self::assertSame($database,(string)$b->query('SELECT DATABASE()')->fetchColumn());
        $table='bm_lock_test_'.bin2hex(random_bytes(8));
        $a->exec("CREATE TABLE $table (id BIGINT PRIMARY KEY, owner_id BIGINT NULL) ENGINE=InnoDB");
        try {
            $a->exec("INSERT INTO $table (id,owner_id) VALUES (1,NULL),(2,NULL)");
            $b->exec('SET SESSION innodb_lock_wait_timeout=1');
            $a->beginTransaction();
            $a->query("SELECT id FROM $table WHERE id=1 FOR UPDATE")->fetchColumn();
            $a->exec("UPDATE $table SET owner_id=7 WHERE id=1");
            $b->beginTransaction();
            try {
                $b->query("SELECT id FROM $table WHERE id=1 FOR UPDATE")->fetchColumn();
                self::fail('Second connection acquired an uncommitted project lock.');
            } catch(PDOException $e){
                self::assertSame(1205,(int)$e->errorInfo[1]);
            } finally {
                if($b->inTransaction())$b->rollBack();
            }
            $b->beginTransaction();
            self::assertSame(2,(int)$b->query("SELECT id FROM $table WHERE id=2 FOR UPDATE")->fetchColumn());
            $b->commit();
            $a->commit();
            $b->beginTransaction();
            self::assertSame(7,(int)$b->query("SELECT owner_id FROM $table WHERE id=1 FOR UPDATE")->fetchColumn());
            self::assertSame(0,$b->exec("UPDATE $table SET owner_id=8 WHERE id=1 AND owner_id IS NULL"));
            $b->commit();
            self::assertSame(7,(int)$a->query("SELECT owner_id FROM $table WHERE id=1")->fetchColumn());

            $a->beginTransaction();
            $a->exec("UPDATE $table SET owner_id=9 WHERE id=2");
            $a->rollBack();
            $b->beginTransaction();
            self::assertNull($b->query("SELECT owner_id FROM $table WHERE id=2 FOR UPDATE")->fetchColumn());
            $b->commit();
        } finally {
            if($a->inTransaction())$a->rollBack();
            if($b->inTransaction())$b->rollBack();
            $a->exec("DROP TABLE $table");
        }
    }
}
