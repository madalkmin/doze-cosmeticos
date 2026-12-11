<?php
// Copie este arquivo para config.php e preencha. O config.php NÃO vai para o GitHub (.gitignore).
// Na HostGator o PHP roda no mesmo servidor do MySQL, então o host é "localhost".
return [
    'db_host' => 'localhost',
    'db_nome' => 'NOME_DO_BANCO',
    'db_usuario' => 'USUARIO_DO_BANCO',
    'db_senha' => 'SENHA_DO_BANCO',

    // NFC-e pelo BrasilNFE (ver docs/brasilnfe.md). Variáveis de ambiente BRASILNFE_* têm prioridade sobre estes valores.
    // Vazio = integração desligada (a NFC-e continua simulada).
    'brasilnfe_token' => '',
    // 2 = homologação (teste, sem valor fiscal) · 1 = produção. Só mude para 1 com o contador de acordo.
    'brasilnfe_ambiente' => '2',
    // Opcional: código do grupo tributário cadastrado no painel do BrasilNFE (aplica CFOP/CSOSN/PIS/COFINS do grupo)
    'brasilnfe_cod_tributacao' => '',
    // Padrões usados quando não há grupo tributário (confirmar com o contador)
    'brasilnfe_cfop' => '5102',
    'brasilnfe_csosn' => '102',
    'brasilnfe_pis_cofins_cst' => '99',
];
