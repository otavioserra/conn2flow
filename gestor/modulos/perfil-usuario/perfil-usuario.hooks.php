<?php
function perfil_usuario_distribuido_login_hook($id_usuarios) {
    gestor_incluir_biblioteca('modulo-distribuido');
    // REQ-315: o painel abre já com os módulos do plano vigente (não bloqueia se o Central não responder).
    modulo_distribuido_sincronizar_login();
    modulo_distribuido_login_sucesso((int)$id_usuarios);
}
