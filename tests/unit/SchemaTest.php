<?php

use PHPUnit\Framework\TestCase;

/** The schema stays portable: names within Oracle's 30 characters, no reserved column names, files in step. */
class SchemaTest extends TestCase
{
    public function testNames(): void
    {
        $reserved = array( 'day', 'size', 'order', 'group', 'key', 'level', 'comment', 'user', 'date', 'number', 'session', 'uid', 'file', 'mode', 'access' );
        foreach ( expPackageRegistrySchema::definition() as $table => $def )
        {
            $this->assertLessThanOrEqual( 30, strlen( $table ) );
            foreach ( array_keys( $def['fields'] ) as $field )
            {
                $this->assertLessThanOrEqual( 30, strlen( $field ), $field );
                $this->assertNotContains( $field, $reserved, "$table.$field" );
            }
            foreach ( array_keys( $def['indexes'] ) as $index )
                $this->assertLessThanOrEqual( 30, strlen( $index ), $index );
        }
    }

    public function testDbaFileMatchesTheDefinition(): void
    {
        $schema = null;
        include dirname( __DIR__, 2 ) . '/share/db_schema.dba';
        unset( $schema['_info'] );
        $definition = expPackageRegistrySchema::definition();
        ksort( $definition );
        $this->assertSame( $definition, $schema );
        foreach ( array( 'mysql', 'postgresql', 'sqlite', 'oracle' ) as $engine )
        {
            $sql = (string) file_get_contents( dirname( __DIR__, 2 ) . "/sql/$engine/schema.sql" );
            foreach ( array_keys( $definition ) as $table )
                $this->assertMatchesRegularExpression( "/CREATE TABLE (IF NOT EXISTS )?$table\\b/", $sql, "$engine $table" );
            $this->assertFileExists( dirname( __DIR__, 2 ) . "/sql/$engine/upgrade.sql" );
        }
        $this->assertFileExists( dirname( __DIR__, 2 ) . '/sql/mongodb/schema.json' );
    }
}
