CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_model`
(
    `id`          INT(10) UNSIGNED    NOT NULL AUTO_INCREMENT,
    `name`        VARCHAR(255)        NOT NULL,
    `description` TEXT                         DEFAULT NULL,
    `settings`    LONGTEXT            NOT NULL,
    `active`      TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
    `lock_version` INT(10) UNSIGNED   NOT NULL DEFAULT 0,
    `creation_key` CHAR(32) CHARACTER SET ascii DEFAULT NULL,
    `date_add`    DATETIME            NOT NULL,
    `date_upd`    DATETIME            NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_dfkb_m_creation_key` (`creation_key`)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_model_option`
(
    `id`                 INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_model`           INT(10) UNSIGNED NOT NULL,
    `id_attribute_group` INT(10) UNSIGNED NOT NULL,
    `default_id_attribute` INT(10) UNSIGNED NOT NULL,
    `position`           INT(10) UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_dfkb_mo_model_group` (`id_model`, `id_attribute_group`),
    CONSTRAINT `fk_dfkb_mo_model`
        FOREIGN KEY (`id_model`) REFERENCES `_DB_PREFIX_drsoft_fr_kit_builder_model` (`id`)
            ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_model_option_value`
(
    `id`              INT(10) UNSIGNED    NOT NULL AUTO_INCREMENT,
    `id_model_option` INT(10) UNSIGNED    NOT NULL,
    `id_attribute`    INT(10) UNSIGNED    NOT NULL,
    `code`            VARCHAR(32)         NOT NULL,
    `position`        INT(10) UNSIGNED    NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_dfkb_mov_option_attribute` (`id_model_option`, `id_attribute`),
    UNIQUE KEY `uniq_dfkb_mov_option_code` (`id_model_option`, `code`),
    CONSTRAINT `fk_dfkb_mov_option`
        FOREIGN KEY (`id_model_option`) REFERENCES `_DB_PREFIX_drsoft_fr_kit_builder_model_option` (`id`)
            ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_model_parameter`
(
    `id`            INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_model`      INT(10) UNSIGNED NOT NULL,
    `code`          VARCHAR(64)      NOT NULL,
    `label`         VARCHAR(255)     NOT NULL,
    `unit`          VARCHAR(32)               DEFAULT NULL,
    `default_value` DECIMAL(20, 6)   NOT NULL DEFAULT 0,
    `position`      INT(10) UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_dfkb_mp_model_code` (`id_model`, `code`),
    CONSTRAINT `fk_dfkb_mp_model`
        FOREIGN KEY (`id_model`) REFERENCES `_DB_PREFIX_drsoft_fr_kit_builder_model` (`id`)
            ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_model_line`
(
    `id`                INT(10) UNSIGNED    NOT NULL AUTO_INCREMENT,
    `id_model`          INT(10) UNSIGNED    NOT NULL,
    `code`              VARCHAR(64)         NOT NULL,
    `label`             VARCHAR(255)        NOT NULL,
    `position`          INT(10) UNSIGNED    NOT NULL DEFAULT 0,
    `resolver`          LONGTEXT            NOT NULL,
    `quantity_formula`  VARCHAR(1000)       NOT NULL,
    `line_condition`    LONGTEXT                     DEFAULT NULL,
    `attribute_mapping` LONGTEXT                     DEFAULT NULL,
    `active`            TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_dfkb_ml_model_code` (`id_model`, `code`),
    CONSTRAINT `fk_dfkb_ml_model`
        FOREIGN KEY (`id_model`) REFERENCES `_DB_PREFIX_drsoft_fr_kit_builder_model` (`id`)
            ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_model_revision`
(
    `id`          INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_model`    INT(10) UNSIGNED NOT NULL,
    `revision`    INT(10) UNSIGNED NOT NULL,
    `snapshot`    LONGTEXT         NOT NULL,
    `id_employee` INT(10) UNSIGNED          DEFAULT NULL,
    `date_add`    DATETIME         NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_dfkb_mr_model_revision` (`id_model`, `revision`),
    CONSTRAINT `fk_dfkb_mr_model`
        FOREIGN KEY (`id_model`) REFERENCES `_DB_PREFIX_drsoft_fr_kit_builder_model` (`id`)
            ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_kit`
(
    `id`                 INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_product`         INT(10) UNSIGNED NOT NULL,
    `id_model`           INT(10) UNSIGNED NOT NULL,
    `parameters`         LONGTEXT         NOT NULL,
    `settings`           LONGTEXT                  DEFAULT NULL,
    `status`             VARCHAR(16)      NOT NULL DEFAULT 'new',
    `last_sync_date`     DATETIME                  DEFAULT NULL,
    `last_sync_revision` INT(10) UNSIGNED          DEFAULT NULL,
    `lock_version`       INT(10) UNSIGNED NOT NULL DEFAULT 0,
    `date_add`           DATETIME         NOT NULL,
    `date_upd`           DATETIME         NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_dfkb_k_product` (`id_product`),
    KEY `idx_dfkb_k_model` (`id_model`),
    CONSTRAINT `fk_dfkb_k_model`
        FOREIGN KEY (`id_model`) REFERENCES `_DB_PREFIX_drsoft_fr_kit_builder_model` (`id`)
            ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_kit_combination`
(
    `id`                   INT(10) UNSIGNED    NOT NULL AUTO_INCREMENT,
    `id_kit`               INT(10) UNSIGNED    NOT NULL,
    `id_product_attribute` INT(10) UNSIGNED    NOT NULL,
    `signature`            VARCHAR(255) CHARACTER SET ascii NOT NULL,
    `composition`          LONGTEXT            NOT NULL,
    `price`                DECIMAL(20, 6)      NOT NULL DEFAULT 0,
    `weight`               DECIMAL(20, 6)      NOT NULL DEFAULT 0,
    `reference`            VARCHAR(64)         NOT NULL DEFAULT '',
    `date_computed`        DATETIME            NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_dfkb_kc_combination` (`id_product_attribute`),
    UNIQUE KEY `uniq_dfkb_kc_kit_signature` (`id_kit`, `signature`),
    CONSTRAINT `fk_dfkb_kc_kit`
        FOREIGN KEY (`id_kit`) REFERENCES `_DB_PREFIX_drsoft_fr_kit_builder_kit` (`id`)
            ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_component_index`
(
    `id_product`           INT(10) UNSIGNED NOT NULL,
    `id_product_attribute` INT(10) UNSIGNED NOT NULL DEFAULT 0,
    `id_kit`               INT(10) UNSIGNED NOT NULL,
    PRIMARY KEY (`id_product`, `id_product_attribute`, `id_kit`),
    KEY `idx_dfkb_ci_kit` (`id_kit`),
    CONSTRAINT `fk_dfkb_ci_kit`
        FOREIGN KEY (`id_kit`) REFERENCES `_DB_PREFIX_drsoft_fr_kit_builder_kit` (`id`)
            ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_order_composition`
(
    `id`                   INT(10) UNSIGNED    NOT NULL AUTO_INCREMENT,
    `id_order`             INT(10) UNSIGNED    NOT NULL,
    `id_order_detail`      INT(10) UNSIGNED    NOT NULL,
    `id_product`           INT(10) UNSIGNED    NOT NULL,
    `id_product_attribute` INT(10) UNSIGNED    NOT NULL DEFAULT 0,
    `reference`            VARCHAR(64)         NOT NULL DEFAULT '',
    `name`                 VARCHAR(255)        NOT NULL,
    `quantity_per_kit`     INT(10) UNSIGNED    NOT NULL,
    `quantity_total`       INT(10) UNSIGNED    NOT NULL,
    `stock_applied`        INT(10)             NOT NULL DEFAULT 0,
    `date_add`             DATETIME            NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_dfkb_oc_line_component` (`id_order_detail`, `id_product`, `id_product_attribute`),
    KEY `idx_dfkb_oc_order` (`id_order`)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE IF NOT EXISTS `_DB_PREFIX_drsoft_fr_kit_builder_sync_log`
(
    `id`             INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
    `id_kit`         INT(10) UNSIGNED NOT NULL,
    `id_product`     INT(10) UNSIGNED NOT NULL,
    `id_employee`    INT(10) UNSIGNED          DEFAULT NULL,
    `trigger_source` VARCHAR(32)      NOT NULL,
    `status`         VARCHAR(16)      NOT NULL DEFAULT 'running',
    `counts`         LONGTEXT                  DEFAULT NULL,
    `errors`         LONGTEXT                  DEFAULT NULL,
    `previous`       LONGTEXT                  DEFAULT NULL,
    `date_add`       DATETIME         NOT NULL,
    `date_end`       DATETIME                  DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_dfkb_sl_kit_status` (`id_kit`, `status`),
    KEY `idx_dfkb_sl_product` (`id_product`)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;
