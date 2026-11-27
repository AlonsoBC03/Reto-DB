const translations = {
    es: {
        app_title: "SpotiAdmin",
        nav_groups: "Grupos",
        nav_members: "Integrantes",
        nav_debtors: "Deudores",
        nav_logout: "Salir",
        btn_new_member: "Nuevo Integrante",
        btn_new_group: "Nuevo Grupo",
        search_placeholder: "Buscar por nombre o correo...",
        filter_all: "Todos los estados",
        filter_paid: "Al corriente",
        filter_pending: "Pendiente",
        filter_late: "Atrasado",
        btn_filter: "Filtrar",
        th_member: "Integrante",
        th_group: "Grupo / Admin",
        th_charge_day: "Día Cobro",
        th_balance: "Saldo a Favor",
        th_debt: "Adeudo Actual",
        th_status: "Estado",
        th_actions: "Acciones",
        debtors_title: "Tabla de Deudores (Consulta JOIN)",
        confirm_delete: "¿Estás seguro de eliminar este registro? Esta acción también borrará su historial de pagos.",
        btn_pay: "Abonar",
        btn_edit: "Editar",
        btn_delete: "Eliminar",
        request_access: "Solicitar Acceso",
        access_pending: "Pendiente de aprobación",
        access_approved: "Acceso autorizado"
    },
    en: {
        app_title: "SpotiAdmin",
        nav_groups: "Groups",
        nav_members: "Members",
        nav_debtors: "Debtors",
        nav_logout: "Logout",
        btn_new_member: "New Member",
        btn_new_group: "New Group",
        search_placeholder: "Search by name or email...",
        filter_all: "All statuses",
        filter_paid: "Up to date",
        filter_pending: "Pending",
        filter_late: "Overdue",
        btn_filter: "Filter",
        th_member: "Member",
        th_group: "Group / Admin",
        th_charge_day: "Billing Day",
        th_balance: "Credit Balance",
        th_debt: "Current Debt",
        th_status: "Status",
        th_actions: "Actions",
        debtors_title: "Debtors Table (JOIN Query)",
        confirm_delete: "Are you sure you want to delete this record? This will also delete their payment history.",
        btn_pay: "Pay",
        btn_edit: "Edit",
        btn_delete: "Delete",
        request_access: "Request Access",
        access_pending: "Pending approval",
        access_approved: "Access granted"
    }
};

function applyTheme(theme) {
    document.documentElement.setAttribute("data-theme", theme);
    localStorage.setItem("spoti_theme", theme);
}

function applyLang(lang) {
    localStorage.setItem("spoti_lang", lang);
    document.querySelectorAll("[data-i18n]").forEach(el => {
        const key = el.getAttribute("data-i18n");
        if (translations[lang] && translations[lang][key]) {
            if (el.tagName === "INPUT") el.placeholder = translations[lang][key];
            else el.textContent = translations[lang][key];
        }
    });
}

document.addEventListener("DOMContentLoaded", () => {
    const savedTheme = localStorage.getItem("spoti_theme") || "light";
    const savedLang = localStorage.getItem("spoti_lang") || "es";

    applyTheme(savedTheme);
    applyLang(savedLang);

    const themeBtn = document.getElementById("themeToggle");
    if (themeBtn) {
        themeBtn.addEventListener("click", () => {
            const current = document.documentElement.getAttribute("data-theme");
            applyTheme(current === "dark" ? "light" : "dark");
        });
    }

    const langSelect = document.getElementById("langSelect");
    if (langSelect) {
        langSelect.value = savedLang;
        langSelect.addEventListener("change", (e) => applyLang(e.target.value));
    }

    // Validación Bootstrap en cliente
    document.querySelectorAll(".needs-validation").forEach(form => {
        form.addEventListener("submit", event => {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add("was-validated");
        }, false);
    });
});

function confirmarEliminacion(id, nombre) {
    const lang = localStorage.getItem("spoti_lang") || "es";
    document.getElementById("deleteMemberId").value = id;
    document.getElementById("deleteModalText").textContent = `${translations[lang].confirm_delete} (${nombre})`;
    new bootstrap.Modal(document.getElementById("deleteModal")).show();
}

function abrirModalPago(id, nombre, adeudo) {
    document.getElementById("payMemberId").value = id;
    document.getElementById("payMemberName").textContent = nombre;
    document.getElementById("payDebtInfo").textContent = `$${adeudo} MXN`;
    new bootstrap.Modal(document.getElementById("payModal")).show();
}