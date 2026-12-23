# Controlo de Vacinação Infantil (PHP + XAMPP)

Sistema de gestão de vacinação para o Centro Médico Maria de Fátima, desenvolvido com PHP 8.0, MariaDB e frontend em HTML/CSS/JS puros.

**Estado: sistema funcional em desenvolvimento local**, com autenticação, gestão de crianças e encarregados,
vacinação, stock, faltosos, relatórios, gestão de utilizadores e transcrição de vacinas externas.

## Requisitos
- XAMPP com PHP 8.0+
- MariaDB/MySQL
- Navegador moderno com suporte a CSS Grid e Flexbox

## Ambiente de desenvolvimento local (XAMPP)

### Configuração do Apache
Para desenvolvimento local com XAMPP:
- Acesso principal: `http://localhost/vacinacao-infantil-fase1a/vacinas/public/login.php`
- Apache permite Override: `AllowOverride All` em `C:/xampp/apache/conf/httpd.conf`
- Sistema de segurança por .htaccess: recusa acesso à raiz, permite só `public/`

### Arquivos de segurança (Apache 2.4)
- `.htaccess` (raiz): `Require all denied` - nega acesso a tudo
- `public/.htaccess`: `Require all granted` - permite acesso só à interface pública

### Pastas protegidas (403 Forbidden)
- `database/` - arquivos SQL da estrutura
- `config/` - configurações da aplicação
- `app/` - código backend PHP
- `arquivo_cloudflare/` - arquivos do ambiente Cloudflare (versão original)
- `.git/` - repositório Git
- `bin/`, `docs/` - pastas de documentação

### Aviso importante
Este sistema de .htaccess é **exclusivo para desenvolvimento local**. Em produção, a raiz do site será diretamente a pasta `public/` e as outras pastas ficarão fora do alcance do navegador.

## Arquitetura do sistema

### Backend PHP
- `app/core/helpers.php` - Funções auxiliares (configuração, formatação de datas, URL base)
- `app/core/modulos.php` - Permissões, sessões, auditoria e componentes comuns
- `app/core/criancas.php` - Cadastro e validação de crianças e encarregados
- `app/core/vacinacao.php` / `transcricao.php` - Vacinações, anulamentos e transcrição de cartões externos
- `app/core/stock.php` / `faltosos.php` - Stock e cálculo indicativo do calendário
- `app/core/relatorios.php` / `relatorio_geral.php` - Relatórios e exportação
- `app/core/autopreenchimento.php` - Catálogo isolado de perfis fictícios para demonstração
- `app/views/partials/` - Templates reutilizáveis (head.php, foot.php)
- `config/config.local.php` - Configuração do nome do posto e modo de pré-visualização

### Frontend
- `public/assets/css/` - Estilos em módulos separados
  - `variaveis.css` - Variáveis de design e paleta de cores
  - `base.css` - Estilos base e tipografia com fontes Inter
  - `icones.css` - Sistema de ícones com mask-image (Lucide)
  - `componentes.css` - Componentes reutilizáveis (botões, formulários)
  - `layout.css` - Layout responsivo e grade
  - `paginas/` - Estilos específicos por página (login.css, painel.css)
  - `previa.css` - Estilos para modo de pré-visualização
  - `impressao.css` - Impressão do cartão em A5 por defeito ou A4, a preto e branco
- `public/assets/js/` - JavaScript modular
  - `ui/dom.js` - Criação de elementos segura contra XSS
  - `ui/login.js` e `ui/painel.js` - Interface original do sistema
  - `app.js` - Arranque da aplicação (adaptado para pré-visualização)
  - `pesquisa-dinamica.js`, `autopreenchimento.js`, `sessao.js`, `fila.js` e outros módulos
    específicos de cada funcionalidade
- `public/shared/` - Regras compartilhadas (validações, perfis)

### Banco de dados
- `database/schema.sql` - Estrutura base das tabelas
- `database/seeds/` - Dados de exemplo e calendário vacinal
- `database/migrations/` - Migrações idempotentes e não destrutivas
- `bin/criar_admin.php` - Script para criar conta administradora inicial

### Recursos estáticos
- `public/assets/icons/` - Ícones SVG em formato Lucide
- `public/assets/fonts/` - Fontes Inter (woff2)

## Funcionalidades implementadas

### Interface web
- ✅ Página de login com campos de usuário e senha
- ✅ Painel principal com navegação responsiva
- ✅ Sistema de ícones dinâmicos (herdam cor do texto)
- ✅ Formatação de datas em português
- ✅ Saudação personalizada (Bom dia/Boa tarde/Boa noite)
- ✅ Layout responsivo com barra lateral e grade de cartões
- ✅ Lista de faltosos agregada por criança, com filtros combináveis e pesquisa dinâmica
- ✅ Relatório geral reservado à administração, com impressão e exportação CSV por período
- ✅ Preparação manual de avisos WhatsApp para faltosos, com registo auditável e sem dados clínicos
- ✅ Cadastro, edição e consulta de crianças e encarregados
- ✅ Vacinação no posto, vacinação externa, anulação e histórico auditado
- ✅ Gestão de lotes, movimentos e saldo calculado
- ✅ Transcrição de vacinas de cartão externo, por validar pela enfermagem
- ✅ Preenchimento automático a partir do catálogo isolado de perfis fictícios
- ✅ Gestão de utilizadores, reativação, desativação e reposição de palavra-passe
- ✅ Pesquisa dinâmica, fila de atendimento e relatórios por perfil

### Avisos WhatsApp
O sistema regista o contacto antes de abrir o WhatsApp e prepara uma mensagem manual
que contém apenas o primeiro nome da criança e o convite para visitar o centro. Não
é usada uma API nem são enviados dados clínicos. A funcionalidade pode ser controlada
pelas configurações `whatsapp_faltosos_ativo`, `whatsapp_indicativo` (por defeito,
`244`) e `whatsapp_mensagem_modelo` (`{centro}` e `{primeiro_nome}` são os marcadores
disponíveis). A integração automática com a API oficial da Meta fica prevista para
uma fase 2, sujeita a análise de consentimento, privacidade e custos.

### Modo pré-visualização
> ⚠️ **Removido na Fase 1b:** O sistema agora requer autenticação real para acessar o painel.

### Sistema de segurança
- Hash de senhas com password_hash() + password_verify()
- Sessões HTTP-only e SameSite Strict
- Tokens CSRF para formulários
- Controle de acesso a recursos estáticos via .htaccess
- Bloqueio temporário após 5 tentativas de login falhadas
- Registo de tentativas de login para auditoria

## Testes

Os testes são executados em linha de comandos e usam contas com prefixo exclusivo
`teste.auto.*`. Cada suite cria e limpa apenas os registos que criou; não reativa,
desativa ou altera hashes de contas `demo.*` ou `admin.rangel`.

```powershell
& "C:\xampp\php\php.exe" tests\verificar_faseI.php
& "C:\xampp\php\php.exe" tests\verificar_pesquisa.php
node tests\verificar_pesquisa_cliente.js
```

As suites PHP principais estão em `tests/verificar_*.php`; os testes de cliente estão
em `tests/verificar_*_cliente.js`. A Fase I mantém 762 verificações e pode ser
executada consecutivamente sem deixar resíduos.

## Limites conhecidos
- Ambiente previsto para desenvolvimento local com XAMPP.
- O catálogo de demonstração contém apenas dados fictícios e não consulta
  crianças ou encarregados reais.
- A transcrição externa não altera stock.
- A integração automática com WhatsApp permanece fora do âmbito.

## Estrutura de arquivos
```
vacinas/
├── public/                 # Interface acessível via web
│   ├── assets/             # Recursos estáticos
│   │   ├── css/           # Estilos organizados por módulo
│   │   ├── js/            # JavaScript modular
│   │   ├── icons/        # Ícones SVG
│   │   └── fonts/        # Fontes Inter
│   ├── login.php          # Página de login
│   └── painel.php         # Painel principal
├── app/                   # Código backend PHP
│   └── core/             # Lógica central
├── database/             # Esquema, seeds e migrações
├── config/               # Configurações locais
├── tests/               # Scripts de verificação
├── bin/                  # Scripts CLI seguros
└── arquivo_cloudflare/   # Versão original em Cloudflare
```
