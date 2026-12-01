-- exp_package_registry upgrade statements for tables that exist already, cumulative, oldest first;
-- ./console ext:exp_package_registry:install-schema runs the ones whose column or index is missing (new tables
-- come from schema.sql). Never edit a released statement; add the next release's below it.

-- 1.0.0: the first schema; nothing to upgrade.
