# TOTEM SENAI 4.0

Sistema completo de **Comunicação Visual, Gestão de Mídias e Painel Industrial (TV / Totem)** desenvolvido para o ecossistema **SENAI** (com configurações regionais para **Uberaba / FIEMG Regional Vale do Rio Grande**).

A solução reúne em uma única plataforma web o gerenciamento de campanhas (fotos e vídeos), avisos programados com prazo de validade, mapa dinâmico de salas e instrutores, mural comemorativo de aniversariantes, letreiro digital (*ticker*), previsão do tempo, agregador de notícias da indústria e geração de pílulas técnicas com Inteligência Artificial (**Google Gemini**), além de contar com um **modo dedicado e otimizado para Raspberry Pi / hardware embarcado**.

---

## 📋 Índice

- [Funcionalidades Principais](#-funcionalidades-principais)
- [Arquitetura e Estrutura de Arquivos](#-arquitetura-e-estrutura-de-arquivos)
- [Modos de Exibição e Roteamento Inteligente](#-modos-de-exibição-e-roteamento-inteligente)
- [Painel Administrativo por Setores](#️-painel-administrativo-por-setores)
- [Parâmetros de URL (Modo Quiosque e Debug)](#-parâmetros-de-url-modo-quiosque-e-debug)
- [Requisitos e Instalação](#️-requisitos-e-instalação)
- [Configurações Importantes](#-configurações-importantes)
- [Endpoints da API](#-endpoints-da-api)
- [Créditos](#-créditos)

---

## 🚀 Funcionalidades Principais

### 📺 Painel de Exibição (`user/`)

- **Carrossel Inteligente Intercalado:** Combina automaticamente slides especiais (avisos, mapa de salas, aniversariantes), mídias locais (2 por ciclo) e *Drops* de notícias/IA.
- **Relógio Sincronizado com o Servidor:** Sincroniza hora e data no fuso `America/Sao_Paulo` via `tv_data.php`, garantindo funcionamento correto mesmo em dispositivos sem bateria RTC (como Raspberry Pi).
- **Previsão do Tempo:** Exibição automática do clima de Uberaba via API **Open-Meteo** (atualização a cada 15 minutos).
- **Letreiro Digital (*Ticker*):** Exibe avisos marcados para o rodapé, felicitações de aniversariantes do dia e mensagens institucionais do SENAI/FIEMG.
- **Drops da Indústria & IA:**
  - Agregação paralela de feeds RSS (`G1 Triângulo`, `Google News` para SENAI Uberaba, FIEMG Regional, SENAI MG, SENAI Nacional, Instagram e LinkedIn) com filtragem semântica e bloqueio de conteúdo político/irrelevante.
  - Geração automática de cards técnicos (*Desafio Técnico*, *Indústria 4.0*, *Profissões* e *Dicas de Oficina*) via **Google Gemini API** (`admin/php/gemini.php`) com histórico anti-repetição e fallback offline.
- **Design Responsivo:** Adaptado para TVs 720p, Full HD, 4K e Totens em modo retrato (*portrait*).

### 🍓 Versão Dedicada para Raspberry Pi (`indexpi.html` / `indexpi.js` / `drops_pi.js`)

Projetada especialmente para dispositivos com pouca memória e CPU limitada (como **Raspberry Pi Zero W v1.1 - 512MB RAM / Single Core ARMv6**):

- **DOM Enxuto:** Renderiza apenas **1 slide por vez** no DOM, removendo e limpando elementos `<video>` anteriores para evitar vazamento de memória.
- **Otimização de Imagens (`img_pi.php`):** Redimensiona automaticamente fotos, mapas de salas e avatares de aniversariantes para no máximo `1280x720` com cache em disco (`uploads/cache_pi/`), mantendo os originais intactos para TVs Full HD/4K.
- **Modo Lite (`pi-lite-mode`):** Desativa *backdrop-filter*, *blur*, animações contínuas pesadas e camada de confetes, utilizando `transform: scaleX()` na barra de progresso.
- **Watchdog e Resiliência:** Pula automaticamente vídeos travados após 15 segundos, mantém cache offline em `localStorage` (`senai_pi_tv_cache`), verifica alterações via `known_hash` MD5 e realiza *auto-reload* ao detectar atualização de arquivos (`app_version`) ou manutenção noturna às 03h.

---

## 📂 Arquitetura e Estrutura de Arquivos

```text
TOTEM-SENAI-4.0/
├── index.php                       # Portal de entrada (inicializa o DB e redireciona quiosques/Pi)
├── index.html                      # Versão estática alternativa do portal de acesso
├── index.js                        # Relógio do portal e login administrativo
├── index.css                       # Estilos do portal inicial
├── config.js                       # Detecção dinâmica da base (window.PROJECT_BASE) e controle de cache
│
├── user/                           # Painel de Exibição (TV / Totem / Quiosque)
│   ├── index.html                  # Roteador automático (PC/Smart TV vs. Raspberry Pi)
│   ├── indexuser.html              # Interface padrão (TVs, Totens e navegadores completos)
│   ├── indexpi.html                # Interface leve e modo quiosque (Raspberry Pi)
│   ├── css/
│   │   └── indexuser.css           # Design System responsivo (Horizontal e Vertical/Retrato)
│   └── js/
│       ├── indexuser.js            # Motor MediaViewer (versão completa)
│       ├── drops.js                # Motor DropsEngine (RSS + Gemini IA)
│       ├── indexpi.js              # Motor MediaViewerPi (1 slide no DOM, watchdog, offline cache)
│       └── drops_pi.js             # Motor DropsEngine otimizado para Pi
│
└── admin/                          # Centro de Controle IHM SENAI
    ├── indexadminsenai.php         # Painel administrativo por setores (S-01 a S-04)
    ├── css/
    │   └── indexadmin.css          # Estilos industriais responsivos + sidebar drawer
    └── js/
        ├── indexadmin.js           # Preview ao vivo (AdminSlideshow) e controle do menu lateral
        ├── upload.js               # Upload drag-and-drop (até 500MB), gestão de mídias e botão IA
        └── admin_features.js       # Gestão de Avisos, Salas (Canvas 1920x1080), Aniversariantes e Importador Intranet
    └── php/
        ├── config.php              # Configurações de banco de dados e diretórios de upload
        ├── db.php                  # Conexão PDO e criação automática do schema e usuário padrão
        ├── schema.sql              # Script SQL completo das tabelas do sistema
        ├── session_config.php      # Configuração segura de sessão (SENAI_ADMIN_SESSION)
        ├── auth_check.php          # Middleware de autenticação das APIs admin
        ├── login.php / logout.php  # Autenticação e encerramento de sessão
        ├── tv_data.php             # Feed consolidado para a TV (com hash MD5 e app_version)
        ├── avisos_api.php          # CRUD de avisos programados
        ├── salas_api.php           # CRUD de ensalamento, configuração e upload de arte de salas
        ├── aniversariantes_api.php # CRUD de aniversariantes, upload de foto/GIF e importação em lote
        ├── upload.php              # Upload de fotos e vídeos de campanhas
        ├── list_uploads.php        # Listagem das mídias cadastradas
        ├── update_time.php         # Ajuste de tempo de exibição de imagens
        ├── delete_item.php         # Exclusão de mídia e limpeza de cache Pi
        ├── img_pi.php              # Redimensionador de imagens sob demanda (máx. 1280x720)
        ├── get_drops.php           # Agregador RSS paralelo (cURL multi) com cache local
        ├── gemini.php              # Integração Google Gemini API (batch_drops, daily_tip, daily_quiz)
        └── reset_db.php            # Utilitário administrativo para reset das tabelas midias e usuarios
```

---

## 🔄 Modos de Exibição e Roteamento Inteligente

**Na raiz (`index.php` / `index.html`):**

- Detecta parâmetros `?kiosk=1`, hardware ARM/Raspberry Pi (via User-Agent, `platform` ou renderer WebGL VC4/V3D/VideoCore/Broadcom) ou dispositivos fracos em tela cheia e redireciona automaticamente para `./user/index.html`.
- Para abrir o portal manualmente em um dispositivo embarcado, adicione `?portal=1`.

**Em `user/index.html`:**

- Avalia arquitetura ARM, navegadores embarcados (Midori, Epiphany, Cog, WPE), quantidade de núcleos/RAM (<= 2) e renderer WebGL (VideoCore, SwiftShader, llvmpipe, softpipe).
- Redireciona automaticamente para `indexpi.html` (hardware limitado) ou `indexuser.html` (hardware padrão).

---

## 🛠️ Painel Administrativo por Setores

O painel (`admin/indexadminsenai.php`) é dividido em 4 estações de trabalho para facilitar a operação por diferentes setores da unidade:

### S-01 · Avisos com Prazo (Coordenação)

- Criação de comunicados com data/hora de início e término (`inicio_em` e `fim_em`).
- Níveis de sinalização: **Atenção** (`warning`), **Urgente** (`urgent`) e **Informativo** (`info`).
- Modelos rápidos pré-preenchidos (Substituição de Instrutor, Troca de Sala e Aviso Urgente) e opção de exibição simultânea no letreiro inferior.

### S-02 · Salas & Instrutores (Pedagógico)

- Cadastro de Sala/Laboratório, Curso/Turma, Instrutor, Turno (Manhã, Tarde, Noite, Integral) e Status (Em Aula, Substituição, Sala Alterada, Disponível).
- Exibição na TV em modo **Lista**, **Imagem** ou **Ambos**.
- **Gerador de Arte HD integrado:** Renderiza automaticamente a grade de salas em um Canvas 1920x1080, permitindo baixar em PNG ou publicar diretamente como imagem na TV.

### S-03 · Aniversariantes (RH / Pessoas)

- Cadastro único com foto ou GIF animado, dia/mês e múltiplas mensagens de homenagem de alunos e colegas (1 por linha).
- Na TV, exibe o mural do mês atual (6 por página) e, no dia exato do aniversário, gera uma tela comemorativa exclusiva para o aniversariante do dia.
- **Importador da Intranet FIEMG (Uberaba):** Permite importar colaboradores da Intranet via Bookmarklet de 1 clique (`postMessage`), upload de arquivo `.json`/`.html` ou script de console (capturando nomes, cargos/unidades e fotos em base64).
- Gerador de arte comemorativa PNG 1920x1080.

### S-04 · Mídias & IA (Comunicação)

- Upload múltiplo (drag & drop) de imagens (JPG, PNG, GIF) e vídeos (MP4, WEBM, MOV) com limite de 500MB.
- Controle de duração (em segundos) por imagem, pesquisa, exclusão e preview em tempo real.
- Botão para geração imediata de novas dicas técnicas via Gemini IA com pré-visualização em modal.

---

## 🔗 Parâmetros de URL (Modo Quiosque e Debug)

| URL / Parâmetro | Descrição |
|---|---|
| `index.php?portal=1` | Força a exibição do portal de acesso mesmo em Raspberry Pi |
| `index.php?kiosk=1` | Redireciona imediatamente para o painel de exibição |
| `user/index.html?versao=pi` ou `?pi=1` | Força o uso da versão leve (`indexpi.html`) |
| `user/index.html?versao=normal` ou `?pi=0` | Força o uso da versão completa (`indexuser.html`) |
| `user/indexpi.html?lite=0` | Desativa as restrições visuais do `pi-lite-mode` |
| `user/indexpi.html?video=0` | Desabilita reprodução de vídeos na versão Pi |
| `user/indexpi.html?drops=0` | Desabilita os cards de notícias/IA na versão Pi |
| `user/indexpi.html?sound=1` | Tenta iniciar vídeos com áudio desmutado automaticamente |

---

## ⚙️ Requisitos e Instalação

### Requisitos do Servidor

- **PHP 8.0+** com as extensões:
  - `pdo_mysql`
  - `curl`
  - `gd` (necessária para o redimensionamento em `img_pi.php`)
  - `exif` (opcional, recomendada para correção de orientação em fotos JPEG)
  - `mbstring` e `libxml` / `simplexml`
- **MySQL 5.7+ / MariaDB 10.3+**
- Servidor Web **Apache** ou **Nginx** (ajustar `upload_max_filesize` e `post_max_size` no `php.ini` caso envie vídeos de até 500MB).

### Passo a Passo de Instalação

1. Clone ou copie os arquivos para o diretório do seu servidor web (ex: `/var/www/html/totem/` ou `htdocs/Totem/`).

2. Configure o banco de dados em `admin/php/config.php`:

   ```php
   define('DB_HOST', 'localhost');
   define('DB_USER', 'seu_usuario');
   define('DB_PASS', 'sua_senha');
   define('DB_NAME', 'seu_banco');
   ```

3. Crie o banco de dados (opcionalmente importe `admin/php/schema.sql`, ou apenas acesse `index.php` uma vez para que `db.php` crie automaticamente todas as tabelas e o usuário inicial).

4. Configure permissões de escrita para o usuário do servidor web nas pastas de upload e cache:
   - `admin/uploads/photos/`
   - `admin/uploads/videos/`
   - `admin/uploads/salas/`
   - `admin/uploads/aniversariantes/`
   - `admin/uploads/cache_pi/`
   - `admin/php/` (para gravação dos arquivos `cache_*.json`, `history_*.json` e `.schema_ready_v2`)

---

## 🔐 Configurações Importantes

### Acesso Administrativo Padrão

Na primeira inicialização sem usuários cadastrados, `admin/php/db.php` cria o usuário `admin` com a senha padrão definida no código (`Senai@2026`). **Altere a senha no banco de dados após a implantação em produção.**

### Chave da API Google Gemini

Para ativar a geração de pílulas técnicas por IA em tempo real, insira sua chave do Google AI Studio em `admin/php/gemini.php`:

```php
define('GEMINI_API_KEY', 'SUA_CHAVE_AQUI');
```

Caso a chave não esteja configurada ou a API falhe, o sistema utiliza automaticamente um conjunto variado de cards técnicos offline de fallback.

### Timezone

Os scripts PHP operam explicitamente em `America/Sao_Paulo`.

---

## 📡 Endpoints da API

| Endpoint | Método | Autenticação | Finalidade |
|---|---|---|---|
| `admin/php/tv_data.php` | GET | Pública | Retorna mídias, avisos ativos, salas, aniversariantes, hora do servidor e hash |
| `admin/php/get_drops.php` | GET | Pública | Retorna notícias filtradas de feeds RSS com cache de 5 minutos |
| `admin/php/gemini.php` | GET | Pública | Gera cards IA (`?action=batch_drops`, `daily_tip`, `daily_quiz`) |
| `admin/php/img_pi.php` | GET | Pública | Redimensiona imagens para Raspberry Pi (`?tipo=...&f=...`) |
| `admin/php/login.php` | POST | Pública | Autentica o acesso ao painel administrativo |
| `admin/php/avisos_api.php` | GET / POST | Sessão | Lista, cria, edita, pausa e exclui avisos programados |
| `admin/php/salas_api.php` | GET / POST | Sessão | Gerencia lista de salas, configurações e upload da arte |
| `admin/php/aniversariantes_api.php` | GET / POST | Sessão | Gerencia aniversariantes, fotos/GIFs e importação em lote |
| `admin/php/upload.php` | POST | Sessão | Faz upload de fotos e vídeos para campanhas |
| `admin/php/list_uploads.php` | GET | Sessão | Lista campanhas cadastradas |
| `admin/php/update_time.php` | POST | Sessão | Atualiza o tempo de exibição de uma imagem |
| `admin/php/delete_item.php` | POST | Sessão | Remove mídia e limpa seu cache otimizado |

---

## 👨‍💻 Créditos

Desenvolvido por **Lenon Yuri** — SENAI (Sistema de Comunicação Industrial e Gestão de Mídias).