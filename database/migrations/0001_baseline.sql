-- site/0001_baseline.sql — the Sun Reef Rentals tables as they exist on the live database (MariaDB 10.11),
-- read from the live server on 2026-12-03 with SHOW CREATE TABLE (structure only, no data).
-- Tables are ordered so the foreign keys resolve on an empty database.
--
-- Quirks kept as they are on live (fix them in later, additive migrations if ever needed):
--   * vehicles.name/type/slug are utf8mb3; prices are FLOAT; order_requests.key has two identical FULLTEXT indexes
--   * vehicles.base_price_XCD, vehicle_discounts.price_XCD and vehicles.times_requested are not used by the site
--
-- On the live server these tables already exist, so this file must NOT be run there. Record it
-- as applied instead:   php core/bin/migrate.php --mark-applied=site/0001_baseline.sql

CREATE TABLE `vehicles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(30) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `type` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `slug` varchar(99) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
  `showing` tinyint(4) NOT NULL DEFAULT 1,
  `landing_order` int(11) DEFAULT NULL,
  `base_price_XCD` float NOT NULL,
  `base_price_USD` float NOT NULL,
  `insurance` tinyint(4) NOT NULL DEFAULT 0,
  `times_requested` int(11) NOT NULL DEFAULT 0,
  `people` tinyint(4) NOT NULL DEFAULT 4,
  `bags` int(11) DEFAULT NULL,
  `doors` tinyint(4) NOT NULL DEFAULT 4,
  `4wd` tinyint(4) NOT NULL DEFAULT 0,
  `ac` tinyint(4) NOT NULL DEFAULT 1,
  `manual` tinyint(4) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vehicle_discounts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `price_XCD` float NOT NULL,
  `price_USD` float NOT NULL,
  `days` tinyint(4) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `vehicle_discounts_ibfk_1` (`vehicle_id`),
  CONSTRAINT `vehicle_discounts_ibfk_1` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `add_ons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `cost` decimal(10,2) DEFAULT NULL,
  `description` mediumtext NOT NULL,
  `abbr` varchar(100) NOT NULL,
  `fixed_price` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `contact_info` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `driver_license` varchar(50) DEFAULT NULL,
  `hotel` varchar(50) DEFAULT NULL,
  `country_or_region` varchar(50) DEFAULT NULL,
  `street` varchar(100) DEFAULT NULL,
  `town_or_city` varchar(50) DEFAULT NULL,
  `state_or_county` varchar(50) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(100) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `order_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key` varchar(100) NOT NULL,
  `pick_up` datetime NOT NULL,
  `drop_off` datetime NOT NULL,
  `pick_up_location` varchar(50) NOT NULL,
  `drop_off_location` varchar(50) NOT NULL,
  `confirmed` tinyint(1) NOT NULL DEFAULT 0,
  `contact_info_id` int(11) NOT NULL,
  `sub_total` decimal(10,2) NOT NULL,
  `car_id` int(11) NOT NULL,
  `days` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `car_id` (`car_id`),
  KEY `contact_info_id` (`contact_info_id`),
  FULLTEXT KEY `key` (`key`),
  FULLTEXT KEY `key_2` (`key`),
  CONSTRAINT `order_requests_ibfk_1` FOREIGN KEY (`car_id`) REFERENCES `vehicles` (`id`),
  CONSTRAINT `order_requests_ibfk_2` FOREIGN KEY (`contact_info_id`) REFERENCES `contact_info` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `order_request_add_ons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_request_id` int(11) NOT NULL,
  `add_on_id` int(11) NOT NULL,
  `quantity` int(11) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `order_request_id` (`order_request_id`),
  KEY `add_on_id` (`add_on_id`),
  CONSTRAINT `order_request_add_ons_ibfk_1` FOREIGN KEY (`order_request_id`) REFERENCES `order_requests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `order_request_add_ons_ibfk_2` FOREIGN KEY (`add_on_id`) REFERENCES `add_ons` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
