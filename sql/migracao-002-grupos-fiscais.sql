-- Doze Cosméticos · migração 002: grupos fiscais (dados da nota fiscal por tipo de produto)
-- Para bancos criados ANTES desta mudança. Importar UMA vez pelo phpMyAdmin (selecione o banco > Importar).
-- Bancos novos já recebem tudo pelo schema.sql. Se aparecer "Duplicate column" ou "already exists", a migração já foi feita.
--
-- Grupo fiscal = regra tributária de um tipo de produto (ex.: "Maquiagem (ST)"), definida com a contadora:
-- CFOP, CSOSN, CEST e CST de PIS/COFINS. O produto guarda só o NCM e o grupo.

CREATE TABLE IF NOT EXISTS grupos_fiscais (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  cfop CHAR(4) NOT NULL,                 -- ex.: 5102 (sem ST) · 5405 (com ST)
  csosn VARCHAR(4) NOT NULL,             -- ICMS no Simples Nacional, ex.: 102 · 500
  cest CHAR(7) NULL,                     -- obrigatório quando o produto tem substituição tributária
  pis_cofins_cst CHAR(2) NOT NULL,       -- CST de PIS e COFINS
  cod_tributacao VARCHAR(40) NULL,       -- opcional: código da regra tributária cadastrada no painel do BrasilNFE
  ncm_padrao CHAR(8) NULL,               -- NCM sugerido ao escolher o grupo no cadastro do produto
  criado_em DATETIME NOT NULL,
  atualizado_em DATETIME NOT NULL,
  UNIQUE KEY uk_grupos_fiscais_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE produtos
  ADD COLUMN ncm CHAR(8) NULL AFTER fiscal,
  ADD COLUMN grupo_fiscal_id INT UNSIGNED NULL AFTER ncm,
  ADD CONSTRAINT fk_produtos_grupo_fiscal FOREIGN KEY (grupo_fiscal_id) REFERENCES grupos_fiscais(id) ON DELETE SET NULL;

-- Aproveita o NCM do campo antigo "NCM / CFOP" (ex.: "3304.10.00 / 5102") quando ele tem 8 números.
-- Atenção: o cadastro vinha com "3304.10.00 / 5102" PRÉ-PREENCHIDO; produtos salvos sem mexer nesse campo ficam
-- com NCM 33041000 (maquiagem para lábios). Confira os NCMs na tela de Produtos depois da migração.
UPDATE produtos SET ncm = REPLACE(REPLACE(TRIM(SUBSTRING_INDEX(fiscal, '/', 1)), '.', ''), ' ', '')
  WHERE ncm IS NULL AND fiscal IS NOT NULL
    AND CHAR_LENGTH(REPLACE(REPLACE(TRIM(SUBSTRING_INDEX(fiscal, '/', 1)), '.', ''), ' ', '')) = 8;
