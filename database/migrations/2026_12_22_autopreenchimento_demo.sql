-- Catálogo isolado de perfis fictícios para demonstrações.
CREATE TABLE IF NOT EXISTS perfis_demo (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipo ENUM('crianca', 'encarregado') NOT NULL,
    nome VARCHAR(100) NOT NULL,
    data_nascimento DATE NULL,
    sexo ENUM('M', 'F') NULL,
    encarregado_perfil_id BIGINT UNSIGNED NULL,
    parentesco VARCHAR(50) NULL,
    telefone VARCHAR(20) NULL,
    telefone_alt VARCHAR(20) NULL,
    morada VARCHAR(500) NULL,
    bairro_nome VARCHAR(100) NULL,
    origem VARCHAR(20) NOT NULL DEFAULT 'manual',
    seed_chave VARCHAR(50) NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    criado_por BIGINT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    eliminado_em DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_perfis_demo_seed (seed_chave),
    KEY idx_perfis_demo_nome (tipo, nome),
    KEY idx_perfis_demo_estado (tipo, ativo, eliminado_em),
    CONSTRAINT fk_perfis_demo_encarregado FOREIGN KEY (encarregado_perfil_id)
        REFERENCES perfis_demo (id) ON DELETE RESTRICT,
    CONSTRAINT fk_perfis_demo_criado_por FOREIGN KEY (criado_por)
        REFERENCES utilizadores (id) ON DELETE RESTRICT,
    CONSTRAINT ck_perfis_demo_tipo_dados CHECK (
        (tipo = 'crianca' AND data_nascimento IS NOT NULL AND sexo IS NOT NULL)
        OR tipo = 'encarregado'
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Catálogo isolado de perfis fictícios para demonstrações';

ALTER TABLE perfis_demo
    COMMENT='Catálogo isolado de perfis fictícios para demonstrações';

INSERT INTO configuracoes (chave, valor, descricao)
SELECT 'autopreenchimento_ativo', '0', 'Activa o catálogo fictício de demonstração nos formulários'
WHERE NOT EXISTS (SELECT 1 FROM configuracoes WHERE chave = 'autopreenchimento_ativo');

INSERT INTO perfis_demo
    (tipo, nome, parentesco, telefone, telefone_alt, morada, bairro_nome, origem, seed_chave)
VALUES
    ('encarregado','Amélia Kiala','Mãe','900000001','900000101','Rua das Acácias, casa 01','Bairro Horizonte','seed','demo-enc-01'),
    ('encarregado','Bento Muxima','Pai','900000002','900000102','Rua do Mercado, casa 02','Bairro Horizonte','seed','demo-enc-02'),
    ('encarregado','Cândida Lussati','Avó','900000003','900000103','Travessa da Escola, casa 03','Bairro Novo','seed','demo-enc-03'),
    ('encarregado','Domingos Kafuxi','Pai','900000004','900000104','Rua da Mangueira, casa 04','Bairro Novo','seed','demo-enc-04'),
    ('encarregado','Eulália Tchissola','Mãe','900000005','900000105','Avenida da Paz, casa 05','Bairro Central','seed','demo-enc-05'),
    ('encarregado','Fernando Kiala','Tio','900000006','900000106','Rua do Rio, casa 06','Bairro Central','seed','demo-enc-06'),
    ('encarregado','Glória Mavinga','Mãe','900000007','900000107','Travessa do Sol, casa 07','Bairro Horizonte','seed','demo-enc-07'),
    ('encarregado','Hélder Nzuzi','Pai','900000008','900000108','Rua da Liberdade, casa 08','Bairro Novo','seed','demo-enc-08'),
    ('encarregado','Isabel Chivukuvuku','Avó','900000009','900000109','Rua do Jardim, casa 09','Bairro Central','seed','demo-enc-09'),
    ('encarregado','Joaquim Kapenda','Pai','900000010','900000110','Avenida do Kinaxixi, casa 10','Bairro Horizonte','seed','demo-enc-10'),
    ('encarregado','Lurdes Malamba','Mãe','900000011','900000111','Rua da Fonte, casa 11','Bairro Novo','seed','demo-enc-11'),
    ('encarregado','Mateus Kandimba','Pai','900000012','900000112','Travessa das Palmeiras, casa 12','Bairro Central','seed','demo-enc-12'),
    ('encarregado','Nádia Sango','Mãe','900000013','900000113','Rua da Serra, casa 13','Bairro Horizonte','seed','demo-enc-13'),
    ('encarregado','Paulo Tchissola','Tio','900000014','900000114','Rua do Campo, casa 14','Bairro Novo','seed','demo-enc-14'),
    ('encarregado','Rosa Muxima','Mãe','900000015','900000115','Avenida das Flores, casa 15','Bairro Central','seed','demo-enc-15')
ON DUPLICATE KEY UPDATE seed_chave = VALUES(seed_chave);

INSERT INTO perfis_demo
    (tipo, nome, data_nascimento, sexo, encarregado_perfil_id, origem, seed_chave)
SELECT 'crianca', 'Afonso Kiala', '2022-01-15', 'M', id, 'seed', 'demo-cri-01' FROM perfis_demo WHERE seed_chave = 'demo-enc-01'
ON DUPLICATE KEY UPDATE seed_chave = VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Bela Muxima','2021-08-03','F',id,'seed','demo-cri-02' FROM perfis_demo WHERE seed_chave='demo-enc-02'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Caetano Lussati','2023-04-22','M',id,'seed','demo-cri-03' FROM perfis_demo WHERE seed_chave='demo-enc-03'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Dália Kafuxi','2020-12-10','F',id,'seed','demo-cri-04' FROM perfis_demo WHERE seed_chave='demo-enc-04'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Emanuel Tchissola','2024-02-19','M',id,'seed','demo-cri-05' FROM perfis_demo WHERE seed_chave='demo-enc-05'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Fátima Kiala','2022-06-07','F',id,'seed','demo-cri-06' FROM perfis_demo WHERE seed_chave='demo-enc-06'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Gaspar Mavinga','2021-03-26','M',id,'seed','demo-cri-07' FROM perfis_demo WHERE seed_chave='demo-enc-07'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Helena Nzuzi','2023-11-02','F',id,'seed','demo-cri-08' FROM perfis_demo WHERE seed_chave='demo-enc-08'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Inácio Chivukuvuku','2020-09-14','M',id,'seed','demo-cri-09' FROM perfis_demo WHERE seed_chave='demo-enc-09'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Joana Kapenda','2024-05-30','F',id,'seed','demo-cri-10' FROM perfis_demo WHERE seed_chave='demo-enc-10'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Luzia Malamba','2022-10-11','F',id,'seed','demo-cri-11' FROM perfis_demo WHERE seed_chave='demo-enc-11'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Manuel Kandimba','2021-07-08','M',id,'seed','demo-cri-12' FROM perfis_demo WHERE seed_chave='demo-enc-12'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Nuno Sango','2023-01-17','M',id,'seed','demo-cri-13' FROM perfis_demo WHERE seed_chave='demo-enc-13'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Paula Tchissola','2022-04-05','F',id,'seed','demo-cri-14' FROM perfis_demo WHERE seed_chave='demo-enc-14'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
INSERT INTO perfis_demo (tipo,nome,data_nascimento,sexo,encarregado_perfil_id,origem,seed_chave)
SELECT 'crianca','Rita Muxima','2024-07-21','F',id,'seed','demo-cri-15' FROM perfis_demo WHERE seed_chave='demo-enc-15'
ON DUPLICATE KEY UPDATE seed_chave=VALUES(seed_chave);
