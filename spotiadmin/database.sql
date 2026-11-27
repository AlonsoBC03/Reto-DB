CREATE DATABASE IF NOT EXISTS spotiadmin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE spotiadmin;

-- 1. Usuarios del sistema (Admin y Usuario estándar)
CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'usuario') NOT NULL DEFAULT 'usuario',
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Grupos de Spotify Familiar (Máx. 6 integrantes)
CREATE TABLE grupos (
    id_grupo INT AUTO_INCREMENT PRIMARY KEY,
    nombre_grupo VARCHAR(80) NOT NULL,
    id_admin INT NOT NULL,
    dia_cobro TINYINT NOT NULL CHECK (dia_cobro BETWEEN 1 AND 28),
    tarifa_mensual DECIMAL(8,2) NOT NULL DEFAULT 60.00,
    recargo_tardio DECIMAL(8,2) NOT NULL DEFAULT 5.00,
    dias_gracia TINYINT NOT NULL DEFAULT 5,
    estado ENUM('activo', 'inactivo') DEFAULT 'activo',
    FOREIGN KEY (id_admin) REFERENCES usuarios(id_usuario) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 3. Permisos de acceso para usuarios estándar a grupos específicos
CREATE TABLE permisos_grupo (
    id_permiso INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    id_grupo INT NOT NULL,
    estado ENUM('pendiente', 'aprobado', 'rechazado') NOT NULL DEFAULT 'pendiente',
    solicitado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_usuario_grupo (id_usuario, id_grupo),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario) ON DELETE CASCADE,
    FOREIGN KEY (id_grupo) REFERENCES grupos(id_grupo) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. ENTIDAD FUERTE: Integrantes (9 campos sin contar PK)
CREATE TABLE integrantes (
    id_integrante INT AUTO_INCREMENT PRIMARY KEY,
    id_grupo INT NOT NULL,
    nombre_completo VARCHAR(100) NOT NULL,
    correo_spotify VARCHAR(120) NOT NULL UNIQUE,
    telefono VARCHAR(20) NOT NULL,
    fecha_ingreso DATE NOT NULL,
    ultimo_mes_pagado DATE NOT NULL,
    saldo_favor DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    estado_pago ENUM('al_corriente', 'pendiente', 'atrasado') NOT NULL DEFAULT 'pendiente',
    notas VARCHAR(255) DEFAULT NULL,
    FOREIGN KEY (id_grupo) REFERENCES grupos(id_grupo) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. ENTIDAD DÉBIL: Pagos (Relación identificadora con integrantes)
CREATE TABLE pagos (
    id_integrante INT NOT NULL,
    num_pago INT NOT NULL,
    monto_pagado DECIMAL(8,2) NOT NULL,
    recargo_aplicado DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    fecha_pago DATE NOT NULL,
    metodo_pago ENUM('transferencia', 'efectivo', 'tarjeta') NOT NULL DEFAULT 'transferencia',
    referencia VARCHAR(80) DEFAULT NULL,
    PRIMARY KEY (id_integrante, num_pago),
    FOREIGN KEY (id_integrante) REFERENCES integrantes(id_integrante) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Usuarios iniciales (Contraseña para ambos: "123456")
INSERT INTO usuarios (nombre, email, password_hash, rol) VALUES
('Administrador Principal', 'admin@spotiadmin.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('Usuario Invitado', 'usuario@spotiadmin.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'usuario');

-- Procedimiento para poblar 18 grupos (6 personas c/u máx), 102 integrantes y 60 pagos
DELIMITER //
CREATE PROCEDURE poblar_datos_spotiadmin()
BEGIN
    DECLARE g INT DEFAULT 1;
    DECLARE m INT DEFAULT 1;
    DECLARE total_m INT DEFAULT 1;
    DECLARE dia_c INT;
    DECLARE est VARCHAR(20);
    DECLARE ult_mes DATE;
    DECLARE saldo DECIMAL(8,2);

    -- Crear 18 grupos (los primeros 8 corresponden a tus grupos base + 10 adicionales para superar 100 integrantes)
    WHILE g <= 18 DO
        SET dia_c = ((g * 3) % 25) + 1;
        INSERT INTO grupos (nombre_grupo, id_admin, dia_cobro, tarifa_mensual, recargo_tardio, dias_gracia)
        VALUES (CONCAT('Plan Familiar Grupo ', g), 1, dia_c, 60.00, 5.00, 5);
        SET g = g + 1;
    END WHILE;

    -- Crear 102 integrantes (máximo 6 por grupo)
    SET g = 1;
    WHILE total_m <= 102 DO
        IF (total_m % 3 = 0) THEN
            SET est = 'atrasado';
            SET ult_mes = DATE_SUB(CURDATE(), INTERVAL 2 MONTH);
            SET saldo = 0.00;
        ELSEIF (total_m % 3 = 1) THEN
            SET est = 'al_corriente';
            SET ult_mes = CURDATE();
            SET saldo = IF(total_m % 4 = 0, 40.00, 0.00);
        ELSE
            SET est = 'pendiente';
            SET ult_mes = DATE_SUB(CURDATE(), INTERVAL 1 MONTH);
            SET saldo = IF(total_m % 5 = 0, 30.00, 0.00);
        END IF;

        INSERT INTO integrantes (id_grupo, nombre_completo, correo_spotify, telefono, fecha_ingreso, ultimo_mes_pagado, saldo_favor, estado_pago, notas)
        VALUES (
            g,
            CONCAT('Integrante ', total_m, ' Apellido', total_m),
            CONCAT('spoti.user', total_m, '@correo.com'),
            CONCAT('378100', LPAD(total_m, 4, '0')),
            DATE_SUB(CURDATE(), INTERVAL (total_m % 12 + 1) MONTH),
            ult_mes,
            saldo,
            est,
            IF(saldo > 0, 'Abono parcial/adelantado registrado', 'Sin observaciones')
        );

        -- Insertar 60 registros en la entidad débil (pagos)
        IF total_m <= 60 THEN
            INSERT INTO pagos (id_integrante, num_pago, monto_pagado, recargo_aplicado, fecha_pago, metodo_pago, referencia)
            VALUES (
                total_m,
                1,
                IF(est = 'al_corriente', 60.00, 30.00),
                IF(est = 'atrasado', 5.00, 0.00),
                DATE_SUB(CURDATE(), INTERVAL (total_m % 20) DAY),
                ELT((total_m % 3) + 1, 'transferencia', 'efectivo', 'tarjeta'),
                CONCAT('REF-2026-', LPAD(total_m, 4, '0'))
            );
        END IF;

        SET m = m + 1;
        IF m > 6 THEN
            SET m = 1;
            SET g = g + 1;
        END IF;
        SET total_m = total_m + 1;
    END WHILE;
END //
DELIMITER ;

CALL poblar_datos_spotiadmin();
DROP PROCEDURE poblar_datos_spotiadmin;