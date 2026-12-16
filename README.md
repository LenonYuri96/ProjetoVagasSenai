# 🏭 Iniciativa 4.0 – Quiosque SENAI

> **Plataforma Educacional & IIoT de Comunicação Digital e Gestão à Vista**  
> **Unidade:** SENAI Uberaba – Centro de Formação Profissional Fidélis Reis  
---

## 📌 Para que serve?

Em instituições de ensino técnico e ambientes industriais, informações essenciais como localização de salas, alterações de instrutores, cronogramas de eventos, orientações de segurança e oportunidades de emprego costumam ficar dispersas em murais físicos estáticos e atendimentos presenciais. Isso gera ruídos de comunicação, atrasos em trocas de turno e sobrecarga no atendimento de secretaria.

O **Quiosque SENAI** resolve esse problema aplicando os conceitos de **Gestão à Vista** e **Indústria 4.0**: ele transforma televisores e totens digitais instalados nos saguões e corredores em uma central inteligente, autônoma e atualizada em tempo real.

Na prática, o sistema serve para:
- **Orientar alunos e visitantes** sobre salas de aula, laboratórios, oficinas e instrutores do turno atual.
- **Comunicar avisos imediatos e programados** (com prazo automático de exibição e modo de alerta crítico).
- **Reforçar a cultura de segurança do trabalho (CIPA)** com contador de dias sem acidentes, EPIs obrigatórios e normas em destaque.
- **Conectar os estudantes à indústria e ao mercado**, exibindo notícias do setor, vagas/oportunidades, cursos abertos e pílulas técnicas geradas por Inteligência Artificial.
- **Humanizar e engajar a comunidade escolar**, celebrando aniversariantes do mês/dia e realizando contagens regressivas para eventos acadêmicos e intervalos.

---

## 🎯 Objetivos

1. **Centralizar a comunicação institucional:** unificar avisos acadêmicos, eventos e comunicados urgentes com alcance imediato.
2. **Otimizar a circulação escolar:** tornar transparente o mapa de salas, oficinas e docentes, reduzindo filas e atrasos nas trocas de turno.
3. **Ampliar a captação e retenção discente:** divulgar continuamente cursos técnicos, de qualificação e de aprendizagem industrial.
4. **Automatizar a curadoria de conteúdo técnico:** reunir notícias do ecossistema industrial e gerar dicas e quizzes técnicos com Inteligência Artificial.
5. **Fomentar a empregabilidade regional:** aproximar aprendizes, técnicos e egressos das oportunidades e demandas das empresas da região.

---

## ✨ Funcionalidades do Sistema

### 🖥️ Painel de Exibição (TV / Totem / Modo Quiosque)
- **Detecção automática de dispositivo:** identifica automaticamente se o acesso é feito por um computador/Smart TV ou por um terminal **Raspberry Pi**, carregando a interface ideal para cada hardware.
- **Carrossel inteligente e dinâmico:** intercala campanhas institucionais (imagens e vídeos), avisos programados, mapa de salas, aniversariantes, CIPA, eventos, notícias e desafios técnicos.
- **Letreiro informativo contínuo (Ticker):** barra inferior com comunicados ativos, previsão de chuva nos horários de saída, eventos próximos e mensagens institucionais.
- **Telemetria local em tempo real:** relógio sincronizado com o servidor e previsão do tempo da unidade (Uberaba-MG).
- **Modo Intervalo / Troca de Turno:** exibe cronômetro regressivo ao vivo durante os horários programados.
- **Modo Unidade Fechada:** tela discreta de repouso (*anti burn-in*) durante madrugadas, sábados e domingos configuráveis.

### 🛠️ Painel Administrativo por Setores
Organizado em **5 setores** para facilitar o uso pelas diferentes equipes da unidade:

- **Setor 01 — Avisos Programados & Defesa Civil:**
  - Cadastro de avisos com data/hora de início e término (saem do ar automaticamente ao expirar), modelos rápidos e opção de **Travar Tela** para comunicados críticos.
  - Monitoramento automático de alertas meteorológicos oficiais (Defesa Civil / INMET) por município.
- **Setor 02 — Mapa de Salas, Cursos e Instrutores:**
  - Grade editável por turno (`Manhã`, `Tarde`, `Noite`, `Integral`) com filtro automático pelo turno vigente.
  - Suporte a exibição em lista dinâmica, imagem pronta ou geração automática de arte **Full HD (1920×1080)** direto no navegador.
- **Setor 03 — Aniversariantes do Mês:**
  - Cadastro com foto ou GIF animado e mensagens de alunos e colegas.
  - Tela comemorativa exclusiva no dia do aniversário, gerador de arte comemorativa e importação facilitada de listas internas.
- **Setor 04 — Mídias & Inteligência Artificial:**
  - Upload *drag-and-drop* de imagens e vídeos (até 500 MB por lote), ajuste individual de tempo de exibição e controle de visibilidade para terminais leves.
  - Integração com **Google Gemini** para gerar pílulas de conhecimento industrial, **Quiz Técnico do Dia** e curadoria automática de notícias industriais.
- **Setor 05 — CIPA, Eventos, Repouso & Monitoramento de TVs:**
  - Painel CIPA com contador automático de dias sem acidentes e recorde histórico.
  - Calendário acadêmico com contagem regressiva para eventos.
  - **Monitoramento em tempo real (Heartbeat)** mostrando quais TVs estão online/offline por local.

---

## ⚙️ Tecnologias Habilitadoras da Indústria 4.0 Aplicadas

- **Interoperabilidade e Edge Computing:** integração contínua entre servidor web central e terminais de exibição embarcados em **Raspberry Pi** operando em modo *Kiosk* autônomo.
- **Inteligência Artificial Generativa Aplicada à Educação:** síntese de dicas técnicas, segurança em oficinas e desafios interativos alinhados aos cursos industriais.
- **Gestão à Vista & Resiliência Operacional:** cache local para manter a exibição funcionando mesmo diante de oscilações momentâneas de rede externa.

---

## 🛠️ Tecnologias Utilizadas

| Camada | Tecnologias |
| :--- | :--- |
| **Exibição (Edge / TV)** | Raspberry Pi OS, Chromium em modo `--kiosk`, HTML5, CSS3 fluido, JavaScript (ES6+) |
| **Painel Administrativo** | HTML5, CSS3, Bootstrap 5, Font Awesome, Canvas API, Web Speech API (Guia por Voz) |
| **Backend & APIs** | PHP 8+, arquitetura modular com persistência relacional via PDO e sessões seguras |
| **Integrações** | Google Gemini API (IA Generativa), Open-Meteo (Clima), INMET (Alertas), Feeds RSS industriais |

---

## 🏗️ Estrutura do Projeto

```text
ProjetoVagasSenai-main/
├── index.php                  # Portal de entrada e detecção inicial de modo Kiosk
├── portal/                    # Estilos e scripts do portal de acesso
├── assets/                    # Recursos compartilhados (configuração global, acessibilidade e imagens)
├── uploads/                   # Repositório de mídias publicadas e cache otimizado para Raspberry Pi
├── backend/
│   ├── core/                  # Inicialização de ambiente, conexão, sessão e proteção de rotas
│   ├── services/              # Serviços de IA (Gemini), coleta de notícias (RSS) e alertas meteorológicos
│   ├── api/                   # Endpoints organizados por domínio (auth, admin e tv)
│   └── cache/                 # Armazenamento temporário de caches em JSON
├── admin/                     # Interface administrativa dividida por setores e prévia de transmissão
└── tv/                        # Player completo (PC/Smart TV) e player leve dedicado (Raspberry Pi)
```

---

## ♿ Acessibilidade e Inclusão

O painel conta com recursos integrados de acessibilidade compatíveis com leitores de tela (NVDA/Orca) e navegação completa por teclado:

- `Alt + 1` a `Alt + 6`: alternar rapidamente entre os setores do painel
- `Alt + V`: ativar/desativar o **Guia por Voz** em português
- `Alt + L` / `Alt + T`: ler todo o setor atual ou apenas listas e tabelas
- `Alt + S`: ouvir resumo geral do sistema
- `Alt + C`: ativar/desativar o **Modo Alto Contraste**
- `Alt + H`: abrir o guia de ajuda e atalhos

---

## 📈 Benefícios para a Unidade e para os Alunos

| Para os Estudantes | Para a Gestão Escolar |
| :--- | :--- |
| Autonomia para localizar salas, oficinas e instrutores rapidamente | Padronização da **Gestão à Vista** entre coordenação, docentes e recepção |
| Acesso constante a eventos, palestras, cursos e oportunidades de mercado | Redução de atendimentos repetitivos na secretaria e agilidade em avisos urgentes |
| Reforço diário de normas de segurança (CIPA/NRs) e conteúdos da Indústria 4.0 | Eliminação de murais impressos e facilidade de replicação para outras unidades |

---

## 🔒 Segurança e Configuração de Ambiente

Por boas práticas de segurança, **nenhuma credencial, senha ou dado de infraestrutura deve ser versionado no repositório**.  
As configurações sensíveis do ambiente (conexão de servidor, credenciais administrativas e chaves de API) são carregadas exclusivamente por variáveis de ambiente locais em arquivo privado protegido e ignorado pelo Git.

---

## 🖥️ Requisitos Mínimos de Operação

- **Terminal de Exibição:** Televisor Full HD / 4K ou Totem Digital com HDMI + Raspberry Pi (Zero W / 3B+ / 4+) ou PC/Smart TV conectado à rede.
- **Servidor:** Apache ou Nginx com PHP 8+ (`pdo_mysql`, `curl`, `gd`, `mbstring`, `xml`, `fileinfo`) e banco relacional MySQL/MariaDB.

---

## 👤 Autoria

Desenvolvido por **Lenon Yuri Silva**  
