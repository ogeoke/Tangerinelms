CREATE TABLE `learning_tiga` (
  `id` INT(11) AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NOT NULL,
  `start_date_time` DATETIME NOT NULL,
  `end_date_time` DATETIME NOT NULL,
  `created_by` INT(11) NOT NULL,
  `status` TINYINT DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL,
  `updated_at` TIMESTAMP NOT NULL,

  FOREIGN KEY (`created_by`) REFERENCES `core_user` (`idst`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE `learning_tiga_comments` (
    `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT(11) NOT NULL,
    `tiga_id` INT(11) NOT NULL,
    `comment` VARCHAR(255) NOT NULL,
    `status` TINYINT DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL,
    `updated_at` TIMESTAMP NOT NULL,

    FOREIGN KEY (`user_id`) REFERENCES `core_user` (`idst`),
    FOREIGN KEY (`tiga_id`) REFERENCES `learning_tiga` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;