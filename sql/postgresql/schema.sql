-- exp_package_registry: the tables exppkg_package, exppkg_version, exppkg_maintainer, exppkg_download, exppkg_license_key, exppkg_scan (postgresql).
-- Generated from expPackageRegistrySchema::definition() by bin/php/install-schema.php --write-files with the kernel's
-- schema handler; ./console ext:exp_package_registry:install-schema creates the same tables in a running installation.

CREATE SEQUENCE IF NOT EXISTS exppkg_package_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;
CREATE TABLE IF NOT EXISTS exppkg_package (
  abandoned integer DEFAULT 0 NOT NULL,
  crawl_requested integer DEFAULT 0 NOT NULL,
  crawled integer DEFAULT 0 NOT NULL,
  created integer DEFAULT 0 NOT NULL,
  credential character varying(80) DEFAULT ''::character varying NOT NULL,
  description character varying(500) DEFAULT ''::character varying NOT NULL,
  dist_mode character varying(16) DEFAULT ''::character varying NOT NULL,
  downloads integer DEFAULT 0 NOT NULL,
  dumped integer DEFAULT 0 NOT NULL,
  homepage character varying(500) DEFAULT ''::character varying NOT NULL,
  id integer DEFAULT nextval('exppkg_package_id_seq'::text) NOT NULL,
  keywords character varying(500) DEFAULT ''::character varying NOT NULL,
  last_error character varying(500) DEFAULT ''::character varying NOT NULL,
  latest character varying(64) DEFAULT ''::character varying NOT NULL,
  license character varying(120) DEFAULT ''::character varying NOT NULL,
  modified integer DEFAULT 0 NOT NULL,
  name character varying(191) DEFAULT ''::character varying NOT NULL,
  readme text,
  replacement character varying(191) DEFAULT ''::character varying NOT NULL,
  repository character varying(500) DEFAULT ''::character varying NOT NULL,
  state character varying(16) DEFAULT 'new'::character varying NOT NULL,
  submitted_by integer DEFAULT 0 NOT NULL,
  "type" character varying(60) DEFAULT ''::character varying NOT NULL,
  vendor character varying(100) DEFAULT ''::character varying NOT NULL,
  visibility character varying(16) DEFAULT 'public'::character varying NOT NULL
);

CREATE UNIQUE INDEX exppkg_package_name ON exppkg_package USING btree ( name );
CREATE INDEX exppkg_package_vendor ON exppkg_package USING btree ( vendor );
CREATE INDEX exppkg_package_crawl ON exppkg_package USING btree ( state, crawled );
ALTER TABLE ONLY exppkg_package ADD CONSTRAINT exppkg_package_pkey PRIMARY KEY ( id );
CREATE SEQUENCE IF NOT EXISTS exppkg_version_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;
CREATE TABLE IF NOT EXISTS exppkg_version (
  blocked integer DEFAULT 0 NOT NULL,
  built integer DEFAULT 0 NOT NULL,
  created integer DEFAULT 0 NOT NULL,
  data text,
  development integer DEFAULT 0 NOT NULL,
  dist_file character varying(500) DEFAULT ''::character varying NOT NULL,
  dist_sha1 character varying(40) DEFAULT ''::character varying NOT NULL,
  dist_sha256 character varying(64) DEFAULT ''::character varying NOT NULL,
  dist_size integer DEFAULT 0 NOT NULL,
  id integer DEFAULT nextval('exppkg_version_id_seq'::text) NOT NULL,
  is_default integer DEFAULT 0 NOT NULL,
  license character varying(120) DEFAULT ''::character varying NOT NULL,
  modified integer DEFAULT 0 NOT NULL,
  package_id integer DEFAULT 0 NOT NULL,
  reference character varying(64) DEFAULT ''::character varying NOT NULL,
  released integer DEFAULT 0 NOT NULL,
  scan_id integer DEFAULT 0 NOT NULL,
  scan_state character varying(16) DEFAULT ''::character varying NOT NULL,
  signature character varying(200) DEFAULT ''::character varying NOT NULL,
  "version" character varying(100) DEFAULT ''::character varying NOT NULL,
  version_normalized character varying(100) DEFAULT ''::character varying NOT NULL
);

CREATE UNIQUE INDEX exppkg_version_pkg ON exppkg_version USING btree ( package_id, version_normalized );
CREATE INDEX exppkg_version_dev ON exppkg_version USING btree ( package_id, development );
ALTER TABLE ONLY exppkg_version ADD CONSTRAINT exppkg_version_pkey PRIMARY KEY ( id );
CREATE TABLE IF NOT EXISTS exppkg_maintainer (
  created integer DEFAULT 0 NOT NULL,
  package_id integer DEFAULT 0 NOT NULL,
  role character varying(16) DEFAULT 'maintainer'::character varying NOT NULL,
  user_id integer DEFAULT 0 NOT NULL
);

CREATE INDEX exppkg_maintainer_user ON exppkg_maintainer USING btree ( user_id );
ALTER TABLE ONLY exppkg_maintainer ADD CONSTRAINT exppkg_maintainer_pkey PRIMARY KEY ( package_id, user_id );
CREATE TABLE IF NOT EXISTS exppkg_download (
  day_key integer DEFAULT 0 NOT NULL,
  hits integer DEFAULT 0 NOT NULL,
  package_id integer DEFAULT 0 NOT NULL,
  version_id integer DEFAULT 0 NOT NULL
);

CREATE INDEX exppkg_download_day ON exppkg_download USING btree ( day_key );
ALTER TABLE ONLY exppkg_download ADD CONSTRAINT exppkg_download_pkey PRIMARY KEY ( package_id, version_id, day_key );
CREATE SEQUENCE IF NOT EXISTS exppkg_license_key_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;
CREATE TABLE IF NOT EXISTS exppkg_license_key (
  created integer DEFAULT 0 NOT NULL,
  expires integer DEFAULT 0 NOT NULL,
  id integer DEFAULT nextval('exppkg_license_key_id_seq'::text) NOT NULL,
  key_hash character varying(64) DEFAULT ''::character varying NOT NULL,
  key_prefix character varying(16) DEFAULT ''::character varying NOT NULL,
  label character varying(255) DEFAULT ''::character varying NOT NULL,
  last_used integer DEFAULT 0 NOT NULL,
  revoked integer DEFAULT 0 NOT NULL,
  scope character varying(1000) DEFAULT ''::character varying NOT NULL,
  user_id integer DEFAULT 0 NOT NULL,
  uses integer DEFAULT 0 NOT NULL
);

CREATE UNIQUE INDEX exppkg_license_key_hash ON exppkg_license_key USING btree ( key_hash );
CREATE INDEX exppkg_license_key_user ON exppkg_license_key USING btree ( user_id );
ALTER TABLE ONLY exppkg_license_key ADD CONSTRAINT exppkg_license_key_pkey PRIMARY KEY ( id );
CREATE SEQUENCE IF NOT EXISTS exppkg_scan_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;
CREATE TABLE IF NOT EXISTS exppkg_scan (
  blocking integer DEFAULT 0 NOT NULL,
  created integer DEFAULT 0 NOT NULL,
  finished integer DEFAULT 0 NOT NULL,
  id integer DEFAULT nextval('exppkg_scan_id_seq'::text) NOT NULL,
  package_id integer DEFAULT 0 NOT NULL,
  results text,
  runner character varying(40) DEFAULT ''::character varying NOT NULL,
  started integer DEFAULT 0 NOT NULL,
  state character varying(16) DEFAULT 'queued'::character varying NOT NULL,
  summary character varying(500) DEFAULT ''::character varying NOT NULL,
  version_id integer DEFAULT 0 NOT NULL
);

CREATE INDEX exppkg_scan_version ON exppkg_scan USING btree ( version_id );
CREATE INDEX exppkg_scan_pkg ON exppkg_scan USING btree ( package_id, created );
ALTER TABLE ONLY exppkg_scan ADD CONSTRAINT exppkg_scan_pkey PRIMARY KEY ( id );
