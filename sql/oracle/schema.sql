-- exp_package_registry: the tables exppkg_package, exppkg_version, exppkg_maintainer, exppkg_download, exppkg_license_key, exppkg_scan (oracle).
-- Generated from expPackageRegistrySchema::definition() by bin/php/install-schema.php --write-files with the kernel's
-- schema handler; ./console ext:exp_package_registry:install-schema creates the same tables in a running installation.

BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_exppkg_package';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/
CREATE TABLE exppkg_package (
  abandoned INTEGER DEFAULT 0 NOT NULL,
  crawl_requested INTEGER DEFAULT 0 NOT NULL,
  crawled INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  credential VARCHAR2(80),
  description VARCHAR2(500),
  dist_mode VARCHAR2(16),
  downloads INTEGER DEFAULT 0 NOT NULL,
  dumped INTEGER DEFAULT 0 NOT NULL,
  homepage VARCHAR2(500),
  id INTEGER NOT NULL,
  keywords VARCHAR2(500),
  last_error VARCHAR2(500),
  latest VARCHAR2(64),
  license VARCHAR2(120),
  modified INTEGER DEFAULT 0 NOT NULL,
  name VARCHAR2(191),
  readme CLOB,
  replacement VARCHAR2(191),
  repository VARCHAR2(500),
  state VARCHAR2(16) DEFAULT 'new',
  submitted_by INTEGER DEFAULT 0 NOT NULL,
  type VARCHAR2(60),
  vendor VARCHAR2(100),
  visibility VARCHAR2(16) DEFAULT 'public',
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER exppkg_package_id_tr
BEFORE INSERT ON exppkg_package FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_exppkg_package.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX exppkg_package_crawl ON exppkg_package ( state, crawled );
CREATE UNIQUE INDEX exppkg_package_name ON exppkg_package ( name );
CREATE INDEX exppkg_package_vendor ON exppkg_package ( vendor );
BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_exppkg_version';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/
CREATE TABLE exppkg_version (
  blocked INTEGER DEFAULT 0 NOT NULL,
  built INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  data CLOB,
  development INTEGER DEFAULT 0 NOT NULL,
  dist_file VARCHAR2(500),
  dist_sha1 VARCHAR2(40),
  dist_sha256 VARCHAR2(64),
  dist_size INTEGER DEFAULT 0 NOT NULL,
  id INTEGER NOT NULL,
  is_default INTEGER DEFAULT 0 NOT NULL,
  license VARCHAR2(120),
  modified INTEGER DEFAULT 0 NOT NULL,
  package_id INTEGER DEFAULT 0 NOT NULL,
  reference VARCHAR2(64),
  released INTEGER DEFAULT 0 NOT NULL,
  scan_id INTEGER DEFAULT 0 NOT NULL,
  scan_state VARCHAR2(16),
  signature VARCHAR2(200),
  version VARCHAR2(100),
  version_normalized VARCHAR2(100),
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER exppkg_version_id_tr
BEFORE INSERT ON exppkg_version FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_exppkg_version.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX exppkg_version_dev ON exppkg_version ( package_id, development );
CREATE UNIQUE INDEX exppkg_version_pkg ON exppkg_version ( package_id, version_normalized );
CREATE TABLE exppkg_maintainer (
  created INTEGER DEFAULT 0 NOT NULL,
  package_id INTEGER DEFAULT 0 NOT NULL,
  role VARCHAR2(16) DEFAULT 'maintainer',
  user_id INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( package_id, user_id )
);

CREATE INDEX exppkg_maintainer_user ON exppkg_maintainer ( user_id );
CREATE TABLE exppkg_download (
  day_key INTEGER DEFAULT 0 NOT NULL,
  hits INTEGER DEFAULT 0 NOT NULL,
  package_id INTEGER DEFAULT 0 NOT NULL,
  version_id INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( package_id, version_id, day_key )
);

CREATE INDEX exppkg_download_day ON exppkg_download ( day_key );
BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_exppkg_license_key';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/
CREATE TABLE exppkg_license_key (
  created INTEGER DEFAULT 0 NOT NULL,
  expires INTEGER DEFAULT 0 NOT NULL,
  id INTEGER NOT NULL,
  key_hash VARCHAR2(64),
  key_prefix VARCHAR2(16),
  label VARCHAR2(255),
  last_used INTEGER DEFAULT 0 NOT NULL,
  revoked INTEGER DEFAULT 0 NOT NULL,
  scope VARCHAR2(1000),
  user_id INTEGER DEFAULT 0 NOT NULL,
  uses INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER exppkg_license_key_id_tr
BEFORE INSERT ON exppkg_license_key FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_exppkg_license_key.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX exppkg_license_key_hash ON exppkg_license_key ( key_hash );
CREATE INDEX exppkg_license_key_user ON exppkg_license_key ( user_id );
BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_exppkg_scan';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/
CREATE TABLE exppkg_scan (
  blocking INTEGER DEFAULT 0 NOT NULL,
  created INTEGER DEFAULT 0 NOT NULL,
  finished INTEGER DEFAULT 0 NOT NULL,
  id INTEGER NOT NULL,
  package_id INTEGER DEFAULT 0 NOT NULL,
  results CLOB,
  runner VARCHAR2(40),
  started INTEGER DEFAULT 0 NOT NULL,
  state VARCHAR2(16) DEFAULT 'queued',
  summary VARCHAR2(500),
  version_id INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER exppkg_scan_id_tr
BEFORE INSERT ON exppkg_scan FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_exppkg_scan.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX exppkg_scan_pkg ON exppkg_scan ( package_id, created );
CREATE INDEX exppkg_scan_version ON exppkg_scan ( version_id );
