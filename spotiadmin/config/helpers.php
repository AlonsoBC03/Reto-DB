<?php
session_start();

// Protección XSS
function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

// Protección CSRF
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$token);
}

// Mensajes Flash (éxito, error, advertencia)
function set_flash($type, $msg) {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function get_flash() {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

// Cálculo de deuda real según reglas de SpotiAdmin
function calcular_adeudo($ultimo_mes_pagado, $dia_cobro, $saldo_favor, $tarifa = 60, $recargo = 5, $dias_gracia = 5) {
    $hoy = new DateTime();
    $ultimo = new DateTime($ultimo_mes_pagado);
    
    // Meses transcurridos desde el último pago
    $diff = $ultimo->diff($hoy);
    $meses_adeudo = ($diff->y * 12) + $diff->m;
    
    // Verificar si ya pasó el día de cobro del mes actual
    $dia_actual = (int)$hoy->format('d');
    if ($meses_adeudo === 0 && $dia_actual > $dia_cobro) {
        $meses_adeudo = 1;
    }

    if ($meses_adeudo <= 0) {
        return ['total' => 0.00, 'recargo' => 0.00, 'meses' => 0];
    }

    // Recargo de $5 si pasaron más de 5 días del día de cobro (se mantiene mientras deba)
    $aplica_recargo = ($meses_adeudo > 1) || ($dia_actual > ($dia_cobro + $dias_gracia));
    $monto_recargo = $aplica_recargo ? ($meses_adeudo * $recargo) : 0.00;

    $bruto = ($meses_adeudo * $tarifa) + $monto_recargo;
    $neto = max(0.00, $bruto - (float)$saldo_favor);

    return [
        'total' => round($neto, 2),
        'recargo' => round($monto_recargo, 2),
        'meses' => $meses_adeudo
    ];
}