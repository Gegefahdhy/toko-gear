CREATE DATABASE IF NOT EXISTS `toko_gear`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `toko_gear`;

CREATE TABLE `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `nama` VARCHAR(100) NOT NULL,
  `email` VARCHAR(120) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE `products` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(140) NOT NULL UNIQUE,
  `nama` VARCHAR(150) NOT NULL,
  `kategori` VARCHAR(60) NOT NULL,
  `deskripsi` TEXT NOT NULL,
  `gambar` VARCHAR(255) DEFAULT NULL,
  `aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE `product_variants` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL,
  `sku` VARCHAR(40) NOT NULL UNIQUE,
  `label` VARCHAR(80) NOT NULL,
  `harga` DECIMAL(12, 2) NOT NULL,
  `stok` INT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT `fk_variant_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `cart_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `session_token` VARCHAR(64) DEFAULT NULL,
  `variant_id` INT UNSIGNED NOT NULL,
  `qty` INT UNSIGNED NOT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_cart_user_variant` (`user_id`, `variant_id`),
  UNIQUE KEY `uq_cart_guest_variant` (`session_token`, `variant_id`),
  CONSTRAINT `fk_cart_variant`
    FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `kode_order` VARCHAR(32) NOT NULL UNIQUE,
  `user_id` INT UNSIGNED NOT NULL,
  `penerima` VARCHAR(100) NOT NULL,
  `telepon` VARCHAR(25) NOT NULL,
  `alamat` TEXT NOT NULL,
  `metode_bayar` ENUM('transfer', 'qris', 'cod') NOT NULL,
  `bukti_bayar` VARCHAR(255) DEFAULT NULL,
  `subtotal` DECIMAL(12, 2) NOT NULL,
  `ongkir` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
  `total` DECIMAL(12, 2) NOT NULL,
  `status` ENUM('pending', 'paid', 'packed', 'shipped', 'done', 'cancelled') NOT NULL DEFAULT 'pending',
  `resi` VARCHAR(60) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_order_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `order_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT UNSIGNED NOT NULL,
  `variant_id` INT UNSIGNED DEFAULT NULL,
  `product_name` VARCHAR(150) NOT NULL,
  `variant_label` VARCHAR(80) NOT NULL,
  `unit_price` DECIMAL(12, 2) NOT NULL,
  `qty` INT UNSIGNED NOT NULL,
  CONSTRAINT `fk_item_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_item_variant`
    FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;