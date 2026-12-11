<?php
// REQ-349 — processo isolado: dublês de sessão/variáveis, sem banco real.
error_reporting(E_ALL);
$raiz = $argv[1];
$_GESTOR = ['linguagem-codigo' => 'pt-br', 'url-raiz' => '/'];
$sessao = [];

function gestor_sessao_variavel($k, $v = null) { global $sessao; if ($v !== null) { $sessao[$k] = json_decode(json_encode($v)); return null; } return $sessao[$k] ?? null; }
function gestor_variaveis($p) { return $p['id'] === 'sequence-progress' ? 'Etapa #step# de #total#' : ''; }
function modelo_tag_val($html, $a, $b) { return ''; }
function gestor_asset_version() { return "1"; }

require_once $raiz . '/modulos/forms/forms.widget.php';
require_once $raiz . '/bibliotecas/formulario.php';

$template = '<form class="conn2flow-form" data-form-id="@[[form_id]]@" method="post">'
	. '<!-- item < --><div class="campo"><label>@[[item#label]]@</label><!-- type-input < --><input type="@[[item#type]]@" name="@[[item#name]]@" @[[item#required]]@><!-- type-input > --></div><!-- item > -->'
	. '<button type="submit" class="btn">Enviar</button></form>';
$schema = json_encode(['fields' => [
	['name' => 'name', 'type' => 'text', 'label' => 'Nome', 'required' => true],
	['name' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => true],
	['name' => 'domain', 'type' => 'domain', 'label' => 'Domínio', 'required' => true],
]]);

$r = [];

// 1. omit_fields + submit_label
$html = forms_widget_render_inline(['form_id' => 'plano', 'html' => $template, 'fields_schema' => $schema,
	'omit_fields' => ['name', 'email'], 'submit_label' => 'Continuar para pagamento → $1 \\1']);
$r['omit'] = ['tem_domain' => str_contains($html, 'name="domain"'), 'tem_name' => str_contains($html, 'name="name"'), 'tem_email' => str_contains($html, 'name="email"')];
$r['submit'] = preg_match('/<button[^>]*>([^<]*)<\/button>/', $html, $m) ? $m[1] : null;
$r['omit_csv'] = array_keys(forms_widget_omit_lista('name, email ,'));

// 2. next_url só interno
$r['next_url'] = array_map('forms_widget_next_url', ['/etapa-2/', 'etapa-2/?a=1', 'https://mal.com/', '//mal.com', 'javascript:alert(1)', '/a b']);

// 3. sequência na mesma página: 1ª visível, 2ª oculta, campos ocultos injetados
$s1 = forms_widget_sequencia(['sequence_group' => 'Onboarding!', 'step' => 1, 'total_steps' => 3, 'next_step' => 2]);
$s2 = forms_widget_sequencia(['sequence_group' => 'onboarding', 'step' => 2, 'total_steps' => 3, 'next_url' => '/fim/']);
$h1 = forms_widget_sequencia_envolver('<form method="post"><input name="x"></form>', $s1);
$h2 = forms_widget_sequencia_envolver('<form method="post"><input name="y"></form>', $s2);
$r['seq'] = [
	'grupo' => $s1['group'],
	'h1_oculto' => (bool)preg_match('/^<div[^>]*\bhidden\b/', $h1),
	'h2_oculto' => (bool)preg_match('/^<div[^>]*\bhidden\b/', $h2),
	'h1_progresso' => str_contains($h1, 'Etapa 1 de 3'),
	'h1_campos' => str_contains($h1, '<form method="post"><input type="hidden" name="_c2f_sequence" value="onboarding"><input type="hidden" name="_c2f_step" value="1">'),
	'h1_next' => str_contains($h1, 'data-c2f-next-step="2"'),
	'h2_next_url' => str_contains($h2, 'data-c2f-next-url="/fim/"'),
	'next_invalido' => forms_widget_sequencia(['sequence_group' => 'g', 'step' => 3, 'next_step' => 2])['next_step'],
	'sem_grupo' => forms_widget_sequencia(['form_id' => 'x']),
];

// 4. vínculo de submissões na sessão
$a = formulario_sequencia_registrar(10, ['_c2f_sequence' => 'onboarding', '_c2f_step' => '1']);
$b = formulario_sequencia_registrar(11, ['_c2f_sequence' => 'onboarding', '_c2f_step' => '2', '_c2f_sequence_token' => $a['token']]);
$c = formulario_sequencia_registrar(12, ['_c2f_sequence' => 'onboarding', '_c2f_step' => '2', '_c2f_sequence_token' => 'token-de-outra-pessoa']);
$r['registro'] = [
	'token_hex' => (bool)preg_match('/^[a-f0-9]{32}$/', $a['token']),
	'continua' => $b['token'] === $a['token'] && $b['previous'] === ['1' => 10],
	'alheio_reinicia' => $c['token'] !== $a['token'] && $c['previous'] === [],
	'sem_grupo' => formulario_sequencia_registrar(13, []),
];

// 5. página encadeada: etapa 1 retomada só com o token da própria sessão
$_GET['c2f_seq'] = $c['token'];
$r['retomada'] = forms_widget_sequencia(['sequence_group' => 'onboarding', 'step' => 1])['token'] === $c['token'];
$_GET['c2f_seq'] = 'outro';
$r['retomada_alheia'] = forms_widget_sequencia(['sequence_group' => 'onboarding', 'step' => 1])['token'];

echo json_encode($r, JSON_UNESCAPED_UNICODE);
