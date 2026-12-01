-- exp_package_registry: the tables exppkg_package, exppkg_version, exppkg_maintainer, exppkg_download, exppkg_license_key, exppkg_scan (mysql).
-- Generated from expPackageRegistrySchema::definition() by bin/php/install-schema.php --write-files with the kernel's
-- schema handler; ./console ext:exp_package_registry:install-schema creates the same tables in a running installation.

CREATE TABLE exppkg_package (
  abandoned int(11) NOT NULL DEFAULT '0',
  crawl_requested int(11) NOT NULL DEFAULT '0',
  crawled int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  credential varchar(80) NOT NULL DEFAULT '',
  description varchar(500) NOT NULL DEFAULT '',
  dist_mode varchar(16) NOT NULL DEFAULT '',
  downloads int(11) NOT NULL DEFAULT '0',
  dumped int(11) NOT NULL DEFAULT '0',
  homepage varchar(500) NOT NULL DEFAULT '',
  id int(11) NOT NULL AUTO_INCREMENT,
  keywords varchar(500) NOT NULL DEFAULT '',
  last_error varchar(500) NOT NULL DEFAULT '',
  latest varchar(64) NOT NULL DEFAULT '',
  license varchar(120) NOT NULL DEFAULT '',
  modified int(11) NOT NULL DEFAULT '0',
  name varchar(191) NOT NULL DEFAULT '',
  readme longtext,
  replacement varchar(191) NOT NULL DEFAULT '',
  repository varchar(500) NOT NULL DEFAULT '',
  state varchar(16) NOT NULL DEFAULT 'new',
  submitted_by int(11) NOT NULL DEFAULT '0',
  type varchar(60) NOT NULL DEFAULT '',
  vendor varchar(100) NOT NULL DEFAULT '',
  visibility varchar(16) NOT NULL DEFAULT 'public',
  PRIMARY KEY ( id ),
  UNIQUE KEY exppkg_package_name ( name ),
  KEY exppkg_package_vendor ( vendor ),
  KEY exppkg_package_crawl ( state, crawled )
) ENGINE=InnoDB;

CREATE TABLE exppkg_version (
  blocked int(11) NOT NULL DEFAULT '0',
  built int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  data longtext,
  development int(11) NOT NULL DEFAULT '0',
  dist_file varchar(500) NOT NULL DEFAULT '',
  dist_sha1 varchar(40) NOT NULL DEFAULT '',
  dist_sha256 varchar(64) NOT NULL DEFAULT '',
  dist_size int(11) NOT NULL DEFAULT '0',
  id int(11) NOT NULL AUTO_INCREMENT,
  is_default int(11) NOT NULL DEFAULT '0',
  license varchar(120) NOT NULL DEFAULT '',
  modified int(11) NOT NULL DEFAULT '0',
  package_id int(11) NOT NULL DEFAULT '0',
  reference varchar(64) NOT NULL DEFAULT '',
  released int(11) NOT NULL DEFAULT '0',
  scan_id int(11) NOT NULL DEFAULT '0',
  scan_state varchar(16) NOT NULL DEFAULT '',
  signature varchar(200) NOT NULL DEFAULT '',
  version varchar(100) NOT NULL DEFAULT '',
  version_normalized varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY ( id ),
  UNIQUE KEY exppkg_version_pkg ( package_id, version_normalized ),
  KEY exppkg_version_dev ( package_id, development )
) ENGINE=InnoDB;

CREATE TABLE exppkg_maintainer (
  created int(11) NOT NULL DEFAULT '0',
  package_id int(11) NOT NULL DEFAULT '0',
  role varchar(16) NOT NULL DEFAULT 'maintainer',
  user_id int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( package_id, user_id ),
  KEY exppkg_maintainer_user ( user_id )
) ENGINE=InnoDB;

CREATE TABLE exppkg_download (
  day_key int(11) NOT NULL DEFAULT '0',
  hits int(11) NOT NULL DEFAULT '0',
  package_id int(11) NOT NULL DEFAULT '0',
  version_id int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( package_id, version_id, day_key ),
  KEY exppkg_download_day ( day_key )
) ENGINE=InnoDB;

CREATE TABLE exppkg_license_key (
  created int(11) NOT NULL DEFAULT '0',
  expires int(11) NOT NULL DEFAULT '0',
  id int(11) NOT NULL AUTO_INCREMENT,
  key_hash varchar(64) NOT NULL DEFAULT '',
  key_prefix varchar(16) NOT NULL DEFAULT '',
  label varchar(255) NOT NULL DEFAULT '',
  last_used int(11) NOT NULL DEFAULT '0',
  revoked int(11) NOT NULL DEFAULT '0',
  scope varchar(1000) NOT NULL DEFAULT '',
  user_id int(11) NOT NULL DEFAULT '0',
  uses int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY exppkg_license_key_hash ( key_hash ),
  KEY exppkg_license_key_user ( user_id )
) ENGINE=InnoDB;

CREATE TABLE exppkg_scan (
  blocking int(11) NOT NULL DEFAULT '0',
  created int(11) NOT NULL DEFAULT '0',
  finished int(11) NOT NULL DEFAULT '0',
  id int(11) NOT NULL AUTO_INCREMENT,
  package_id int(11) NOT NULL DEFAULT '0',
  results longtext,
  runner varchar(40) NOT NULL DEFAULT '',
  started int(11) NOT NULL DEFAULT '0',
  state varchar(16) NOT NULL DEFAULT 'queued',
  summary varchar(500) NOT NULL DEFAULT '',
  version_id int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  KEY exppkg_scan_version ( version_id ),
  KEY exppkg_scan_pkg ( package_id, created )
) ENGINE=InnoDB;

