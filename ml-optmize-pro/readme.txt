=== ML Optimize Pro ===
Contributors: mlopesdesign
Tags: performance, cache, optimization, core web vitals, speed, lazy load, cdn, script manager, bloat remover, lcp, inp, cls
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Suite premium de otimizacao WordPress: cache, minify, defer/delay JS, remove unused CSS, lazy load, lazy render, Script Manager, Bloat Remover, Google Fonts local, preload, DB cleanup, CDN, Speculation Rules e Performance Hub.

== Description ==

ML Optimize Pro e a suite premium de otimizacao WordPress feita pela ML Lopes Design. Concentra as melhores praticas do mercado (WP Rocket, Perfmatters, FlyingPress, LiteSpeed, WP-Optimize) em um unico plugin nativo, sem dependencias externas, com auto-update via GitHub e Performance Hub com score CWV.

**Cache premium**
* Page cache em disco com mobile separado
* Cache preloading via sitemap
* Cache lifespan configuravel com purge automatico
* Browser cache (expires headers + ETags)
* Gzip / Brotli detection

**File Optimization (Core Web Vitals)**
* Minify e combine CSS / JS / HTML
* Remove Unused CSS (critical CSS async)
* Defer JavaScript (elimina render-blocking)
* Delay JavaScript execution (aguarda interacao do usuario)
* Load CSS Asynchronously

**Lazy Load & Lazy Render**
* Lazy load nativo de imagens, iframes, videos
* Lazy load de CSS background images
* Substituicao de YouTube iframe por preview image (lite-youtube-embed)
* Lazy render por seletores CSS (footer, sidebar, comentarios, sections)

**Script Manager (estilo Perfmatters)**
* Desabilita scripts e CSS por post / page / post type / arquivo
* Por dispositivo (desktop / mobile) e estado do usuario (logado / deslogado)
* Suporte a Regex
* MU mode para controle total (queries, hooks, inline)
* Excecoes por URL

**Bloat Remover**
* Desabilita emojis, embeds, dashicons, jQuery Migrate, XML-RPC
* Remove query strings, versao do WP, RSD, shortlink, RSS
* Desabilita WooCommerce bloat em paginas nao-shop
* Desabilita Contact Form 7 / Gravity Forms em paginas sem form
* Desabilita Google Maps em todo o site, ativa por excecao
* Heartbeat control (frontend / backend / editor)
* Limita revisoes, autosave, blocos Gutenberg

**Fonts Optimization**
* Self-host Google Fonts (download local)
* Combine e preload de fontes
* font-display: swap automatico
* System fonts first
* Fallback fonts com size-adjust

**Preload & Resource Hints**
* Preload de recursos criticos
* DNS prefetch e preconnect de dominios externos
* Speculation Rules API (link preload nativo no hover)

**Image Optimization**
* Add missing width / height (anti-CLS)
* Lazy load nativo (loading="lazy")
* fetchpriority="high" para imagem LCP
* AVIF / WebP detection

**Database Optimization**
* Limpa revisões, rascunhos automáticos, lixeira, comentários spam e dados temporários vencidos
* Compacta tabelas de até 64 MB
* Só roda quando o administrador pede

**CDN & Compatibility**
* Rewrite de URLs estaticas para CDN
* Exclude paths configuraveis
* Compatibilidade com Cloudflare, BunnyCDN, QUIC.cloud

**Performance Hub**
* Dashboard com score CWV estimado
* Contadores de scripts / CSS / imagens / fonts
* Teste rapido de PageSpeed local
* Export / Import de configuracoes

**Auto-update via GitHub**
* Checagem diaria via cron
* Update direto pelo painel WP
* Instalacao por cima sem perder configuracoes
* Cache de 6h para evitar rate limit

**Seguranca**
* Capability checks em todas as telas
* Nonces em todos os formularios e AJAX
* Sanitizacao de entrada + escape de saida
* Uninstall.php limpa todas as opcoes, transients, cache e MU
* Sem telemetria, sem terceiros, sem credenciais

REST interno: /wp-json/ml-optimize-pro/v1/status
Frontend JS: enfileirado condicionalmente (so carrega se houver otimizacao ativa)
Compatibilidade: WordPress 6.0+ / PHP 7.4+ / Servidor: Apache, Nginx, LiteSpeed

== Installation ==

1. Faca upload do ZIP `ml-optmize-pro-v1.0.0.zip` em Plugins > Adicionar novo > Upload.
2. Ative o plugin.
3. Va em "ML Optimize Pro" no menu lateral.
4. Ative o que quiser — cache ja vem ligado por padrao.
5. Auto-update via GitHub funciona automaticamente.

== Frequently Asked Questions ==

= O plugin substitui WP Rocket e Perfmatters? =
Sim, para a grande maioria dos sites. ML Optimize Pro combina cache, otimizacao de arquivos, script manager, bloat remover e dashboard de performance em um unico plugin premium.

= Funciona com WooCommerce? =
Sim. Ha tratamento de carrinho, checkout e minha conta para nao quebrar o frontend, e limpeza de cart fragments.

= Funciona com page builders (Elementor, Divi, Bricks)? =
Sim. Modulos de Remove Unused CSS e Script Manager tem exclusion lists para os principais builders.

= Tem auto-update? =
Sim, via GitHub Releases. O plugin consulta o repositorio oficial uma vez por dia.

= O cache e compat com Cloudflare APO? =
Sim. A combinacao de cache local + Cloudflare APO entrega TTFB baixo.

= Como desativo uma otimizacao? =
Em ML Optimize Pro > Modulos, desligue o switch. Todas as otimizacoes sao granulares.

== Screenshots ==

1. Performance Hub com score CWV
2. Modulos de cache e file optimization
3. Script Manager estilo Perfmatters
4. Bloat Remover
5. Fontes locais Google Fonts
6. Database cleanup

== Changelog ==

= 1.2.2 =
* Corrigido: texto das listas suspensas do painel apagado ou invisível sobre o fundo escuro. Só cor mudou.

= 1.2.1 =
* Corrigido (crítico): "Reduzir HTML" apagava os scripts e os estilos da página. Agora só tira comentários e espaços repetidos do texto; script, estilo, pre, textarea e code passam intactos.
* Corrigido (crítico): "Reduzir CSS" retirava os arquivos de CSS do site. Agora cada CSS é trocado por uma cópia menor, e só depois que a cópia existe. O CSS do tema não é tocado.
* Corrigido: "Juntar CSS" e "Juntar JavaScript" gravavam em uma pasta sem acesso público e mudavam a ordem dos arquivos. Agora juntam só os vizinhos, no mesmo lugar.
* Corrigido: "Adiar JavaScript" passa a respeitar a dependência entre os scripts (WordPress 6.3 ou mais novo).
* Corrigido: "Desligar ícones do painel no site" derrubava o CSS dos plugins que usam esses ícones.
* Corrigido: "Retirar a versão dos arquivos" junto com o cache do navegador fazia o visitante e o painel usarem CSS e JavaScript antigos depois de uma atualização.
* Corrigido: "Esperar a primeira interação" perdia o endereço de alguns scripts e mudava a ordem deles. Agora todos voltam na mesma ordem.
* "Reduzir JavaScript" fica guardado, mas sem efeito: alterar o código dos scripts podia quebrar o site.
* Gerenciador de scripts: as regras por página e por tipo de conteúdo agora funcionam, com busca pelo título.
* Salvar uma aba refaz o cache, para a mudança aparecer na hora.
* Na atualização, as páginas guardadas são apagadas uma vez. Nenhuma configuração salva muda.

= 1.2.0 =
* Melhorias de segurança.
* Limpeza do banco: passa a usar as funções do próprio WordPress, então campos, categorias e anexos saem junto e os outros plugins são avisados. Não roda mais sozinha: só quando o administrador aperta o botão, com confirmação antes.
* Compactar tabelas: tabelas acima de 64 MB são puladas para não travar o site.
* Cache do navegador (.htaccess): faz a cópia, grava, confere se o site abre e devolve o arquivo original sozinho se não abrir. Desligar a opção agora retira as regras.
* Fontes no próprio site: os arquivos agora vão para a pasta certa e são baixados uma vez só, com a conferência de segurança ligada.
* Painel: as abas voltam a abrir cada uma a sua tela (antes todas mostravam a inicial). As regras do Gerenciador de scripts e as listas com um item por linha agora são gravadas corretamente.
* Painel: aviso quando outro plugin de cache de página está ligado no mesmo site.
* Painel todo em português, com o novo visual e o novo logo.
* As configurações salvas não mudam com a atualização.

= 1.1.3 =
* Melhorias de segurança. Atualização recomendada para todos os sites.
* O cache de páginas é refeito uma vez depois da atualização. Nenhuma configuração muda.

= 1.1.1 =
* Corrigido (crítico): com o plugin ativo sozinho (sem outro plugin ML que carregasse o cliente de licença antes), o site inteiro caía com erro fatal "Class ML_License_Client_V2 not found". O cliente de licença agora é carregado sempre. Nenhuma mudança de comportamento.

= 1.1.0 =
* Licença: o plugin passa a usar a licença do site tools.mlopesdesign.com.br (ML License Hub). Aceita também a chave do Pacote Agência (vale em todos os plugins ML).
* Nova tela "Licença" (menu ML Optimize Pro > Licença, também no fim da barra de abas): situação, plano, validade, ativar chave, começar teste grátis de 30 dias, conferir agora, remover deste site, links para comprar e para Minha conta.
* Teste grátis de 30 dias por site. Quem atualiza recebe o teste sozinho na primeira visita ao painel — nada trava de surpresa.
* Sem teste ou licença: o cache e toda a otimização continuam funcionando no site exatamente como estão (nada é desligado e nenhum dado é apagado). Só o painel fica bloqueado para salvar configurações e para as ações manuais (purgar cache, limpar banco, aplicar regras de cache do navegador, importar/resetar configurações, limpar logs, regras do Script Manager). Ver as telas e exportar a configuração continuam liberados.
* A licença nunca é consultada durante a visita ao site: a conferência é feita no painel e uma vez por dia em segundo plano (cron). Sem internet, o site continua liberado por até 7 dias.
* O loader MU (wp-content/mu-plugins/ml-optmize-pro-mu.php) não mudou.

= 1.0.11 =
* CORRECAO: o loader MU (wp-content/mu-plugins/ml-optmize-pro-mu.php) carregava o plugin mesmo DESATIVADO; agora so carrega quando o plugin esta ativo.
* CORRECAO: o loader MU dava erro fatal no site inteiro se a pasta do plugin fosse removida ou movida; agora confere se o arquivo existe e monta o caminho com WP_PLUGIN_DIR.
* Desativar o plugin remove o loader MU; ativar grava de novo. Sites existentes regravam o loader sozinhos no proximo acesso (painel, site ou cron); se o plugin estava desativado, o loader antigo e removido.
* Desinstalar remove tambem a opcao ml_optimize_pro_bc_applied.

= 1.0.10 =
* Atualizador: passa a ler o repositorio publico ml-optmize-pro-releases (so ZIPs); sites com o repo antigo salvo nas settings migram sozinhos.
* Atualizador: usa apenas o asset exato ml-optmize-pro-vX.Y.Z.zip (sem fallback para qualquer ZIP).
* Atualizador: registra no_update quando nao ha versao nova (controle de auto-update do WP aparece corretamente).
* Icones do plugin na tela de atualizacoes e no modal de detalhes.
* Header Update URI.
* Botao "Checar update" do painel voltou a funcionar (antes dava erro 500).
* Cache do updater respeita a janela de erro (15 min) e e limpo ao trocar de repositorio ou apos atualizar.

= 1.0.9 =
* ROLLBACK CRITICO: v1.0.8 introduziu um BUG FATAL que quebrava o site (white screen of death) ao clicar no menu raiz do plugin. O `register_menu()` em v1.0.8 apontava o parent menu para `render_tab_router`, e o router mapeava `'ml-optmize-pro' => 'dashboard'`, tentando chamar `render_tab_dashboard()`. Porem esse metodo NAO EXISTIA no codigo (so existia `render_dashboard()`, sem prefixo `tab_`). Resultado: `call_user_func(array(__CLASS__, 'render_tab_dashboard'))` disparava `Error: Call to undefined method ML_Optimize_Pro_Admin_Page::render_tab_dashboard()` no momento do clique, quebrando o admin inteiro.
* DECISAO: rollback TOTAL pro codigo de v1.0.7 (que estava funcionando), versionado como 1.0.9. Nada de remendo em hotfix - a feature do motor de menu precisa ser refeita com calma, com testes, e idealmente com prova concreta do bug original (print + console + debug.log) antes de tentar de novo.
* Stable tag corrigido para 1.0.9 (estava travado em 1.0.6 desde o lancamento, falha de versionamento minha).
* Site volta a funcionar identico a v1.0.7. Se voce tem v1.0.8 instalado com o site quebrado: faca update para 1.0.9 (corrige o fatal error).





= 1.0.7 =
* IDENTIDADE VISUAL OFICIAL: paleta trocada de verde #0d7a3a (eu inventei) para TEAL #155e6f (oficial do ml-plugin-base v1.1.1). Cor da marca, brand-dark, brand-soft, sombras, focus ring, gradiente do hero-mark e fundo da pagina admin (linear-gradient) agora batem 1:1 com o plugin base.
* LOGO OFICIAL: adicionado `assets/images/logo-wordpress.png` (mesmo pin/marcador teal usado em TODOS os plugins ML). O hero agora mostra a logo real no lugar do placeholder `<span>ML</span>`. Caminho resolvido via `ML_OPTIMIZE_PRO_URL . 'assets/images/logo-wordpress.png'`.
* EYEBROW OFICIAL: trocado de "ML Optimize Pro" para "ML Lopes Design · Optimize Pro" (padrao do ml-plugin-base v1.1.1, igual "ML Lopes Design · Plugin Base").
* CSS do hero-mark: removido o `<span>ML</span>` styling, adicionado `overflow: hidden` + regras para `<img>` (display block, max-width 100%, max-height 88px, object-fit contain) - mesma logica do `.mlpb-hero-mark img` no plugin base.
* SEM mudanca de slug, prefixo, classes, JS, hooks, options, comportamento, AJAX ou HTML estrutural (so o conteudo do hero-mark/eyebrow e a paleta CSS).
* Backward compatible com 1.0.6.

= 1.0.6 =
* HOTFIX critico: adicionadas 3 classes CSS que faltavam no v1.0.5 e QUEBRARAM o layout. O HTML renderizado usava `.mlopt-grid` (cards do dashboard), `.mlopt-form` (forms das tabs) e `.mlopt-log-msg` (linhas de log), mas o CSS da v1.0.5 só tinha `.mlopt-cards-grid` (eu renomeei sem atualizar o HTML). Resultado: dashboard empilhado em vez de grid, forms sem estilo, e log bagunçado. v1.0.6 adiciona as 3 classes (`.mlopt-grid` compartilha CSS com `.mlopt-cards-grid`; `.mlopt-form` e `.mlopt-log-msg` adicionados diretamente).
* SEM mudanca de identidade visual, JS, hooks, classes, options ou HTML estrutural.
* SEM mudanca de slug, prefixo ou cor da marca.
* Backward compatible com 1.0.5 (so adiciona 3 regras CSS).

**IMPORTANTE pro user:** apos atualizar, faca HARD REFRESH no browser (Ctrl+F5) ou abra em janela anonima. O `?ver=1.0.6` ja quebra o cache de 1 ano do browser, mas se mesmo assim o layout nao aplicar, verifique o plugin de cache do WP (LiteSpeed, W3, WP Rocket) e limpe o cache de CSS.

= 1.0.5 =
* REVERT: identidade visual reescrita pra replicar 1:1 o padrao do plugin base `ml-app-base-core` (cores WP nativas + verde da marca `#0d7a3a`, sem glassmorphism, sem gradient roxo-ciano, sem SVG score ring de 160px, com hero `mlopt-admin-hero` + tabs `mlopt-admin-tabs` no formato `mlcatp-admin-tabs` + cards com border-radius 18px + botoes pill da cor da marca).
* REVERT: `render_header()` reescrito (substitui SVG `<linearGradient roxo-ciano>` por `<div class="mlopt-admin-hero-mark"><span>ML</span></div>`, igual `mlab-admin-hero-mark`).
* REVERT: `render_tabs()` renomeado de `mlopt-tabs`/`mlopt-tab` para `mlopt-admin-tabs`/`mlopt-admin-tab` (padrao `mlcatp-admin-tabs`).
* REVERT: score ring SVG removido do dashboard, substituido por display simples padrao ML (`mlopt-score-display` + `mlopt-score-value-big`, igual `mlcatp-summary-card`).
* REVERT: `wp_add_inline_style( $handle, critical_inline_css() )` removido do `enqueue_assets` (nao precisa mais com o CSS externo replicado 1:1 do base, sem cache de browser segurando CSS antigo).
* REVERT: metodo `critical_inline_css()` removido do admin.php.
* Mantido: enfileiramento sempre em `admin_enqueue_scripts` (sem filtro strpos), nome do objeto JS `mlopt` (consistente com `wp_localize_script`).

= 1.0.4 =
* HOTFIX: adicionado CSS inline critico via `wp_add_inline_style` no `enqueue_assets()`. Renderiza no `<head>` DEPOIS do `<link>` do arquivo externo, com `!important` e alta especificidade, sobrepondo QUALQUER cache (browser, plugin de cache WP, CDN). Garante a identidade visual ML mesmo se o arquivo CSS externo falhar ao carregar.
* HOTFIX: regras criticas de container (gradient), hero (border-left verde 6px), tabs (pill), cards (shadow), score ring (160px), botoes (pill verde) agora duplicadas inline - defesa em profundidade contra cache de browser que prende CSS antigo por 1 ano.

= 1.0.3 =
* HOTFIX: removido filtro strpos no `enqueue_assets` que impedia o CSS admin de ser carregado. Agora o CSS e o JS sao enfileirados em qualquer pagina admin relacionada.
* HOTFIX: corrigido nome do objeto JS no `wp_localize_script` (era `mlopt`, o JS procurava por `MLOptPro` — quebrava todos os handlers AJAX). Agora consistente.

= 1.0.2 =
* IDENTIDADE VISUAL: admin UI reescrito seguindo o padrao visual dos plugins ML (ml-app-base-core, ML Catalogo Pro). Cor da marca verde escuro (#0d7a3a) com brand-soft #e7f4ec, hero com border-left 6px, cards com border-radius 18px e box-shadow suave, tabs pill, botoes pill. Removido glassmorphism e gradient roxo-ciano que nao combinavam com a identidade ML. Prefixo CSS renomeado de `mloptpro-` para `mlopt-` (padrao dos outros ML).

= 1.0.1 =
* HOTFIX: corrigido erro fatal na ativacao em PHP 8.x. O Activator usava `$this->_php_string` dentro de metodo estatico (`mu_loader_template`), o que dispara "Using $this when not in object context" em PHP 8.0+. Trocado por `self::_php_string` e adicionado try/catch granular em cada etapa da ativacao para que uma falha nao quebre o painel.
* HOTFIX: MU loader agora e sempre reescrito na ativacao para curar instalacoes que tenham gravado MU file com erro em tentativas anteriores.

= 1.0.0 =
* Lancamento inicial: cache de pagina, minify CSS/JS, defer/delay JS, remove unused CSS, lazy load, lazy render, script manager, bloat remover, self-host Google Fonts, preload, Speculation Rules, DB cleanup, heartbeat control, CDN rewrite, Performance Hub, auto-update via GitHub.

== Upgrade Notice ==

= 1.1.3 =
Melhorias de segurança. Atualização recomendada para todos os sites.

= 1.1.0 =
Licença pelo site tools.mlopesdesign.com.br com teste grátis de 30 dias (começa sozinho no primeiro acesso ao painel). Sem licença, o cache e a otimização continuam funcionando; só salvar configurações e as ações do painel ficam bloqueadas.

= 1.0.2 =
Atualizacao visual. Toda a UI admin foi reescrita para seguir a identidade visual ML. Sem mudanca de comportamento — atualize por cima sem perder configuracoes.

= 1.0.1 =
Hotfix critico. Se a 1.0.0 deu erro fatal na ativacao, faca upload deste ZIP por cima — o instalador vai normalizar o MU file e ativar normalmente.

= 1.0.0 =
Versao inicial. Cache ja vem ligado por padrao, demais modulos sao opcionais com 1 clique.
