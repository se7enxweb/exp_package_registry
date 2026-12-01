-- exp_package_registry: the tables exppkg_package, exppkg_version, exppkg_maintainer, exppkg_download, exppkg_license_key, exppkg_scan (sqlite).
-- Generated from expPackageRegistrySchema::definition() by bin/php/install-schema.php --write-files with the kernel's
-- schema handler; ./console ext:exp_package_registry:install-schema creates the same tables in a running installation.

CREATE TABLE exppkg_package (
  abandoned INTEGER(11) NOT NULL DEFAULT '0',
  crawl_requested INTEGER(11) NOT NULL DEFAULT '0',
  crawled INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0',
  credential varchar(80) NOT NULL DEFAULT '',
  description varchar(500) NOT NULL DEFAULT '',
  dist_mode varchar(16) NOT NULL DEFAULT '',
  downloads INTEGER(11) NOT NULL DEFAULT '0',
  dumped INTEGER(11) NOT NULL DEFAULT '0',
  homepage varchar(500) NOT NULL DEFAULT '',
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  keywords varchar(500) NOT NULL DEFAULT '',
  last_error varchar(500) NOT NULL DEFAULT '',
  latest varchar(64) NOT NULL DEFAULT '',
  license varchar(120) NOT NULL DEFAULT '',
  modified INTEGER(11) NOT NULL DEFAULT '0',
  name varchar(191) NOT NULL DEFAULT '',
  readme longtext,
  replacement varchar(191) NOT NULL DEFAULT '',
  repository varchar(500) NOT NULL DEFAULT '',
  state varchar(16) NOT NULL DEFAULT 'new',
  submitted_by INTEGER(11) NOT NULL DEFAULT '0',
  type varchar(60) NOT NULL DEFAULT '',
  vendor varchar(100) NOT NULL DEFAULT '',
  visibility varchar(16) NOT NULL DEFAULT 'public'
);

CREATE  INDEX exppkg_package_crawl ON exppkg_package  ( state, crawled );
CREATE  UNIQUE INDEX exppkg_package_name ON exppkg_package  ( name );
CREATE  INDEX exppkg_package_vendor ON exppkg_package  ( vendor );
CREATE TABLE exppkg_version (
  blocked INTEGER(11) NOT NULL DEFAULT '0',
  built INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0',
  data longtext,
  development INTEGER(11) NOT NULL DEFAULT '0',
  dist_file varchar(500) NOT NULL DEFAULT '',
  dist_sha1 varchar(40) NOT NULL DEFAULT '',
  dist_sha256 varchar(64) NOT NULL DEFAULT '',
  dist_size INTEGER(11) NOT NULL DEFAULT '0',
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  is_default INTEGER(11) NOT NULL DEFAULT '0',
  license varchar(120) NOT NULL DEFAULT '',
  modified INTEGER(11) NOT NULL DEFAULT '0',
  package_id INTEGER(11) NOT NULL DEFAULT '0',
  reference varchar(64) NOT NULL DEFAULT '',
  released INTEGER(11) NOT NULL DEFAULT '0',
  scan_id INTEGER(11) NOT NULL DEFAULT '0',
  scan_state varchar(16) NOT NULL DEFAULT '',
  signature varchar(200) NOT NULL DEFAULT '',
  version varchar(100) NOT NULL DEFAULT '',
  version_normalized varchar(100) NOT NULL DEFAULT ''
);

CREATE  INDEX exppkg_version_dev ON exppkg_version  ( package_id, development );
CREATE  UNIQUE INDEX exppkg_version_pkg ON exppkg_version  ( package_id, version_normalized );
CREATE TABLE exppkg_maintainer (
  created INTEGER(11) NOT NULL DEFAULT '0',
  package_id INTEGER(11) NOT NULL DEFAULT '0',
  role varchar(16) NOT NULL DEFAULT 'maintainer',
  user_id INTEGER(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( package_id, user_id )
);

CREATE  INDEX exppkg_maintainer_user ON exppkg_maintainer  ( user_id );
CREATE TABLE exppkg_download (
  day_key INTEGER(11) NOT NULL DEFAULT '0',
  hits INTEGER(11) NOT NULL DEFAULT '0',
  package_id INTEGER(11) NOT NULL DEFAULT '0',
  version_id INTEGER(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( package_id, version_id, day_key )
);

CREATE  INDEX exppkg_download_day ON exppkg_download  ( day_key );
CREATE TABLE exppkg_license_key (
  created INTEGER(11) NOT NULL DEFAULT '0',
  expires INTEGER(11) NOT NULL DEFAULT '0',
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  key_hash varchar(64) NOT NULL DEFAULT '',
  key_prefix varchar(16) NOT NULL DEFAULT '',
  label varchar(255) NOT NULL DEFAULT '',
  last_used INTEGER(11) NOT NULL DEFAULT '0',
  revoked INTEGER(11) NOT NULL DEFAULT '0',
  scope varchar(1000) NOT NULL DEFAULT '',
  user_id INTEGER(11) NOT NULL DEFAULT '0',
  uses INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  UNIQUE INDEX exppkg_license_key_hash ON exppkg_license_key  ( key_hash );
CREATE  INDEX exppkg_license_key_user ON exppkg_license_key  ( user_id );
CREATE TABLE exppkg_scan (
  blocking INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0',
  finished INTEGER(11) NOT NULL DEFAULT '0',
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  package_id INTEGER(11) NOT NULL DEFAULT '0',
  results longtext,
  runner varchar(40) NOT NULL DEFAULT '',
  started INTEGER(11) NOT NULL DEFAULT '0',
  state varchar(16) NOT NULL DEFAULT 'queued',
  summary varchar(500) NOT NULL DEFAULT '',
  version_id INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX exppkg_scan_pkg ON exppkg_scan  ( package_id, created );
CREATE  INDEX exppkg_scan_version ON exppkg_scan  ( version_id );
