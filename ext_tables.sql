CREATE TABLE tx_okaiwriter_configuration (
    site_root_page_id int(11) unsigned DEFAULT '0' NOT NULL,
    endpoint_alias varchar(64) DEFAULT '' NOT NULL,
    UNIQUE KEY site_root (site_root_page_id)
);
