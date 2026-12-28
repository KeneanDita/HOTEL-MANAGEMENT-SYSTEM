-- ============================================================================
-- Hotel Management System - MySQL Database Schema & Sample Data
-- Compatible with MySQL 8.0+ / MariaDB 10.6+
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `hotel_management`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `hotel_management`;

-- Disable FK checks temporarily to allow clean re-import in development
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `hotel_amenities`;
DROP TABLE IF EXISTS `hotel_managers`;
DROP TABLE IF EXISTS `rooms`;
DROP TABLE IF EXISTS `amenities`;
DROP TABLE IF EXISTS `hotels`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. users
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'manager', 'customer') NOT NULL DEFAULT 'customer',
  `phone` VARCHAR(30) NULL DEFAULT NULL,
  `address` VARCHAR(255) NULL DEFAULT NULL,
  `status` ENUM('active', 'inactive', 'suspended') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. hotels
-- ----------------------------------------------------------------------------
CREATE TABLE `hotels` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT NULL,
  `location` VARCHAR(150) NOT NULL,
  `address` VARCHAR(255) NOT NULL,
  `city` VARCHAR(100) NOT NULL,
  `country` VARCHAR(100) NOT NULL,
  `contact_number` VARCHAR(30) NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `category` VARCHAR(50) NOT NULL DEFAULT 'Standard',
  `star_rating` TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `image_path` VARCHAR(255) NULL DEFAULT NULL,
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_hotels_name` (`name`),
  KEY `idx_hotels_location` (`location`),
  KEY `idx_hotels_city` (`city`),
  KEY `idx_hotels_country` (`country`),
  KEY `idx_hotels_category` (`category`),
  KEY `idx_hotels_star_rating` (`star_rating`),
  KEY `idx_hotels_status` (`status`),
  CONSTRAINT `fk_hotels_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `chk_hotels_star_rating`
    CHECK (`star_rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. hotel_managers (M:N: one manager can manage one or multiple hotels)
-- ----------------------------------------------------------------------------
CREATE TABLE `hotel_managers` (
  `hotel_id` BIGINT UNSIGNED NOT NULL,
  `manager_id` BIGINT UNSIGNED NOT NULL,
  `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`hotel_id`, `manager_id`),
  KEY `idx_hotel_managers_manager` (`manager_id`),
  CONSTRAINT `fk_hotel_managers_hotel`
    FOREIGN KEY (`hotel_id`) REFERENCES `hotels` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_hotel_managers_user`
    FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. rooms
-- ----------------------------------------------------------------------------
CREATE TABLE `rooms` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `hotel_id` BIGINT UNSIGNED NOT NULL,
  `room_number` VARCHAR(30) NOT NULL,
  `room_type` VARCHAR(50) NOT NULL,
  `description` TEXT NULL,
  `max_occupancy` TINYINT UNSIGNED NOT NULL,
  `bed_configuration` VARCHAR(100) NOT NULL,
  `price_per_night` DECIMAL(10, 2) NOT NULL,
  `status` ENUM('available', 'maintenance', 'inactive') NOT NULL DEFAULT 'available',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rooms_hotel_number` (`hotel_id`, `room_number`),
  UNIQUE KEY `uq_rooms_id_hotel` (`id`, `hotel_id`),
  KEY `idx_rooms_type` (`room_type`),
  KEY `idx_rooms_price` (`price_per_night`),
  KEY `idx_rooms_occupancy` (`max_occupancy`),
  KEY `idx_rooms_status` (`status`),
  CONSTRAINT `fk_rooms_hotel`
    FOREIGN KEY (`hotel_id`) REFERENCES `hotels` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_rooms_max_occupancy`
    CHECK (`max_occupancy` >= 1),
  CONSTRAINT `chk_rooms_price_positive`
    CHECK (`price_per_night` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. amenities
-- ----------------------------------------------------------------------------
CREATE TABLE `amenities` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL DEFAULT NULL,
  `icon` VARCHAR(100) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_amenities_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. hotel_amenities (M:N)
-- ----------------------------------------------------------------------------
CREATE TABLE `hotel_amenities` (
  `hotel_id` BIGINT UNSIGNED NOT NULL,
  `amenity_id` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`hotel_id`, `amenity_id`),
  KEY `idx_hotel_amenities_amenity` (`amenity_id`),
  CONSTRAINT `fk_hotel_amenities_hotel`
    FOREIGN KEY (`hotel_id`) REFERENCES `hotels` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_hotel_amenities_amenity`
    FOREIGN KEY (`amenity_id`) REFERENCES `amenities` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. bookings
-- Composite FK (room_id, hotel_id) -> rooms(id, hotel_id) guarantees the room
-- always belongs to the booking's hotel at the database level.
-- ----------------------------------------------------------------------------
CREATE TABLE `bookings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` BIGINT UNSIGNED NOT NULL,
  `hotel_id` BIGINT UNSIGNED NOT NULL,
  `room_id` BIGINT UNSIGNED NOT NULL,
  `check_in_date` DATE NOT NULL,
  `check_out_date` DATE NOT NULL,
  `guests_count` TINYINT UNSIGNED NOT NULL,
  `nights` SMALLINT UNSIGNED NOT NULL,
  `price_per_night` DECIMAL(10, 2) NOT NULL,
  `total_price` DECIMAL(10, 2) NOT NULL,
  `status` ENUM('pending', 'confirmed', 'cancelled', 'completed') NOT NULL DEFAULT 'pending',
  `special_requests` TEXT NULL,
  `booking_date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bookings_room_availability` (`room_id`, `status`, `check_in_date`, `check_out_date`),
  KEY `idx_bookings_hotel_status` (`hotel_id`, `status`),
  KEY `idx_bookings_customer_status` (`customer_id`, `status`),
  KEY `idx_bookings_check_in` (`check_in_date`),
  KEY `idx_bookings_room_hotel` (`room_id`, `hotel_id`),
  CONSTRAINT `fk_bookings_customer`
    FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_bookings_hotel`
    FOREIGN KEY (`hotel_id`) REFERENCES `hotels` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_bookings_room_hotel`
    FOREIGN KEY (`room_id`, `hotel_id`) REFERENCES `rooms` (`id`, `hotel_id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_bookings_dates`
    CHECK (`check_out_date` > `check_in_date`),
  CONSTRAINT `chk_bookings_guests`
    CHECK (`guests_count` >= 1),
  CONSTRAINT `chk_bookings_nights`
    CHECK (`nights` >= 1),
  CONSTRAINT `chk_bookings_price`
    CHECK (`price_per_night` > 0),
  CONSTRAINT `chk_bookings_total`
    CHECK (`total_price` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SAMPLE DATA FOR TESTING
-- Demo account credentials:
--   Admin:     admin@hotelms.com      / Admin@123
--   Manager 1: manager1@hotelms.com   / Manager@123
--   Manager 2: manager2@hotelms.com   / Manager@123
--   Customer 1: customer1@hotelms.com / Customer@123
--   Customer 2: customer2@hotelms.com / Customer@123
-- ============================================================================

INSERT INTO `users` (`id`, `full_name`, `email`, `password_hash`, `role`, `phone`, `address`, `status`) VALUES
(1, 'System Administrator', 'admin@hotelms.com',     '$2y$10$XYkgfoH4xcwDaFd8R6yZCOW6J3rI0AO9wbazhcylPgKe5/AY.TjfG', 'admin',    '+251-911-000001', 'Bole Sub-City, Addis Ababa', 'active'),
(2, 'Dawit Bekele',         'manager1@hotelms.com',  '$2y$10$5iTud0rtjlhgjGH8jFflRurytb1JMw3WxfchtHy1X3dMF2w5H3muC', 'manager',  '+251-911-000002', 'Kazanchis, Addis Ababa',     'active'),
(3, 'Hanna Tadesse',        'manager2@hotelms.com',  '$2y$10$SapztSPpKZvdcafSlIZ48O2bcwRgC/QM40eqdSvhgqV6JtqjGYtWO', 'manager',  '+251-911-000003', 'Piazza, Addis Ababa',        'active'),
(4, 'Abel Girma',           'customer1@hotelms.com', '$2y$10$PdQ1ew1UTBjNKSoM2ePJiu4/sNpJJp4PUuikTAXYINmC9b.EQOniG', 'customer', '+251-911-000004', 'CMC, Addis Ababa',           'active'),
(5, 'Meron Alemu',          'customer2@hotelms.com', '$2y$10$AM9d7rTvKOgwGee/bNXUseCbvaWCyglcJ.zjb6zav2cegC5YRkRT2', 'customer', '+251-911-000005', 'Old Airport, Addis Ababa',   'active');

INSERT INTO `hotels` (`id`, `name`, `description`, `location`, `address`, `city`, `country`, `contact_number`, `email`, `category`, `star_rating`, `image_path`, `status`, `created_by`) VALUES
(1, 'Grand Horizon Hotel', 'Flagship five-star city hotel featuring panoramic skyline views, executive suites, and conference halls.', 'Bole', 'Cameroon Street, Plot 14', 'Addis Ababa', 'Ethiopia', '+251-116-100100', 'reservations@grandhorizon.com', 'Luxury',   5, NULL, 'active', 1),
(2, 'Rift Valley Resort',  'Tranquil lakeside resort offering spacious family suites, outdoor pool, and wellness spa.',                'Lakefront', 'Lakeside Drive 22',   'Hawassa',     'Ethiopia', '+251-462-200200', 'stay@riftvalleyresort.com',     'Resort',   4, NULL, 'active', 1),
(3, 'Highland Boutique Inn','Cozy modern boutique hotel near business districts and cultural landmarks.',                             'Kazanchis', 'Menelik II Ave 8',    'Addis Ababa', 'Ethiopia', '+251-115-300300', 'hello@highlandboutique.com',    'Boutique', 4, NULL, 'active', 1);

-- Assign managers (Manager 1 manages Hotels 1 & 3; Manager 2 manages Hotel 2)
INSERT INTO `hotel_managers` (`hotel_id`, `manager_id`) VALUES
(1, 2),
(3, 2),
(2, 3);

INSERT INTO `amenities` (`id`, `name`, `description`, `icon`) VALUES
(1, 'Wi-Fi',           'High-speed wireless internet across all rooms and common areas.', 'wifi'),
(2, 'Swimming Pool',   'Temperature-controlled outdoor swimming pool.',                  'pool'),
(3, 'Restaurant',      'On-site full-service dining restaurant.',                        'restaurant'),
(4, 'Gym',             '24-hour fitness center with modern cardio and weight equipment.','dumbbell'),
(5, 'Parking',         'Complimentary secure on-site parking.',                          'parking'),
(6, 'Spa',             'Full wellness spa with massage and sauna services.',             'spa'),
(7, 'Conference Room', 'Equipped meeting and conference rooms for business guests.',     'conference'),
(8, 'Air Conditioning','Individual climate control in every guest room.',                'ac');

INSERT INTO `hotel_amenities` (`hotel_id`, `amenity_id`) VALUES
(1, 1), (1, 2), (1, 3), (1, 4), (1, 5), (1, 6), (1, 7), (1, 8),
(2, 1), (2, 2), (2, 3), (2, 5), (2, 6), (2, 8),
(3, 1), (3, 3), (3, 4), (3, 5), (3, 8);

INSERT INTO `rooms` (`id`, `hotel_id`, `room_number`, `room_type`, `description`, `max_occupancy`, `bed_configuration`, `price_per_night`, `status`) VALUES
-- Grand Horizon Hotel
(1, 1, '101', 'Single Room', 'Quiet single room ideal for solo business travelers.',           1, '1 Single Bed',        95.00,  'available'),
(2, 1, '102', 'Double Room', 'Comfortable double room with city skyline view.',                2, '1 Queen Bed',         145.00, 'available'),
(3, 1, '201', 'Deluxe Room', 'Spacious deluxe room with lounge area and work desk.',           3, '1 King Bed + Sofa',   210.00, 'available'),
(4, 1, '301', 'Suite',       'Executive suite with separate living room and balcony.',         4, '1 King Bed + 2 Twin', 340.00, 'available'),
(5, 1, '302', 'Twin Room',   'Twin bedroom under scheduled renovation.',                       2, '2 Twin Beds',         150.00, 'maintenance'),
-- Rift Valley Resort
(6, 2, 'L01', 'Double Room', 'Garden-view double room steps away from the pool.',              2, '1 Queen Bed',         130.00, 'available'),
(7, 2, 'L02', 'Deluxe Room', 'Lakefront deluxe room with private veranda.',                    3, '1 King Bed',          195.00, 'available'),
(8, 2, 'L10', 'Suite',       'Family resort suite overlooking the lake.',                      5, '2 Queen Beds + Sofa', 290.00, 'available'),
-- Highland Boutique Inn
(9,  3, 'B1', 'Single Room', 'Minimalist urban single room with soundproof windows.',          1, '1 Single Bed',        80.00,  'available'),
(10, 3, 'B2', 'Twin Room',   'Bright twin room designed for friends or colleagues.',           2, '2 Twin Beds',         120.00, 'available'),
(11, 3, 'B5', 'Deluxe Room', 'Top-floor boutique deluxe room with rooftop terrace access.',    3, '1 King Bed',          175.00, 'available');

-- Sample Bookings using dates relative to CURDATE()
INSERT INTO `bookings` (`id`, `customer_id`, `hotel_id`, `room_id`, `check_in_date`, `check_out_date`, `guests_count`, `nights`, `price_per_night`, `total_price`, `status`, `special_requests`) VALUES
-- Completed past stay (Customer 1)
(1, 4, 1, 2, DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 17 DAY), 2, 3, 145.00, 435.00, 'completed', 'High floor please'),
-- Confirmed upcoming stay (Customer 1)
(2, 4, 1, 3, DATE_ADD(CURDATE(), INTERVAL 5 DAY),  DATE_ADD(CURDATE(), INTERVAL 8 DAY),  2, 3, 210.00, 630.00, 'confirmed', 'Late check-in around 9 PM'),
-- Pending upcoming stay (Customer 2)
(3, 5, 2, 7, DATE_ADD(CURDATE(), INTERVAL 10 DAY), DATE_ADD(CURDATE(), INTERVAL 14 DAY), 2, 4, 195.00, 780.00, 'pending',   'Lake view if available'),
-- Cancelled booking (Customer 2)
(4, 5, 3, 10, DATE_ADD(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 4 DAY),  2, 2, 120.00, 240.00, 'cancelled', 'Change of travel plans'),
-- Confirmed upcoming stay (Customer 2)
(5, 5, 3, 11, DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 9 DAY),  2, 2, 175.00, 350.00, 'confirmed', NULL);
