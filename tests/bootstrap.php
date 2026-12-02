<?php
/**
 * Loads the classes the DB-less tests use, without the kernel. eZPersistentObject is replaced by a small stand-in
 * when the kernel is not loaded, so the value classes can be built from arrays.
 */
if ( !class_exists( 'eZPersistentObject' ) )
{
    class eZPersistentObject
    {
        protected $data = array();
        public function __construct( $row = array() ) { $this->data = (array) $row; }
        public function attribute( $name ) { return isset( $this->data[$name] ) ? $this->data[$name] : null; }
        public function setAttribute( $name, $value ) { $this->data[$name] = $value; }
        public function attributes() { return array_keys( $this->data ); }
    }
}
foreach ( array( 'exppackageregistryschema', 'exppackageregistryobject', 'exppackageregistryversionparser', 'exppackageregistrymetadata',
                 'exppackageregistrymarkdown', 'exppackageregistrylicensekey', 'exppackageregistrysigner', 'exppackageregistrycirunner',
                 'exppackageregistrylocalcirunner', 'exppackageregistryrouter', 'exppackageregistrymatrix', 'exppackageregistryclusterci' ) as $file )
    require_once dirname( __DIR__ ) . '/classes/' . $file . '.php';
