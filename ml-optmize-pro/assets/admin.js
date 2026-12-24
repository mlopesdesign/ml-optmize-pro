/* ==========================================================================
   ML Optimize Pro — Admin JS
   AJAX save (modulos inteiros), purge cache, db cleanup, script rules
   ========================================================================== */
(function($){
	'use strict';
	if (typeof mlopt === 'undefined') return;
	const strings = mlopt.strings || {};

	// Helper: AJAX
	function mloptAjax(action, data) {
		return $.post(mlopt.ajaxUrl, Object.assign({
			action: action,
			nonce: mlopt.nonce
		}, data || {})).fail(function(xhr){
			// Sem licença: o servidor recusa a gravação e explica o motivo.
			const r = xhr && xhr.responseJSON;
			if (r && r.data && r.data.locked && r.data.message) {
				window.alert(r.data.message);
			}
		});
	}

	// Troca o texto do botão sem perder o ícone.
	function setLabel($btn, text) {
		const $icon = $btn.children('.dashicons').detach();
		$btn.text(' ' + text).prepend($icon);
	}
	function fill(text, value) {
		return String(text || '').replace(/%[sd]/, value);
	}

	// Limpeza do banco em etapas: chama de novo enquanto sobrar trabalho.
	function cleanDb($btn, total, skipped) {
		mloptAjax('ml_optimize_pro_run_db_cleanup').done(function(r){
			if (!r || !r.success || !r.data || !r.data.stats) {
				$btn.prop('disabled', false);
				setLabel($btn, (r && r.data && r.data.message) || strings.error);
				return;
			}
			const s = r.data.stats;
			const round = s.revisions + s.autodrafts + s.trash + s.spam + s.transients;
			total += round;
			skipped += s.skipped;
			if (s.more && round > 0) {
				setLabel($btn, fill(strings.dbWorking, total));
				cleanDb($btn, total, skipped);
				return;
			}
			$btn.prop('disabled', false);
			setLabel($btn, fill(strings.dbDone, total) + (skipped ? '. ' + fill(strings.dbSkipped, skipped) : ''));
		}).fail(function(){
			$btn.prop('disabled', false);
			setLabel($btn, strings.error);
		});
	}

	// Show save status
	function setStatus($el, msg, type) {
		$el.removeClass('is-success is-error').addClass('is-visible');
		if (type) $el.addClass('is-' + type);
		$el.text(msg);
		setTimeout(function(){
			$el.removeClass('is-visible is-success is-error');
		}, type === 'error' ? 9000 : 2400);
	}

	// Coleta todos os campos de uma aba.
	function readForm($form, module) {
		const payload = {};
		$form.find('input, textarea, select').each(function(){
			const $f = $(this);
			const name = $f.attr('name');
			if (!name) return;
			if ($f.is(':checkbox')) {
				payload[name] = $f.is(':checked') ? 1 : 0;
			} else if ($f.is(':radio')) {
				if ($f.is(':checked')) payload[name] = $f.val();
			} else {
				payload[name] = $f.val();
			}
		});

		// Script rules: serializa regras em rules_json.
		if (module === 'script_manager') {
			const rules = collectRules();
			payload['rules_json'] = JSON.stringify(rules);
		}
		return payload;
	}

	// Enter num campo salva a aba em vez de sair dela sem salvar.
	$(document).on('submit', '.mlopt-form', function(e){
		const $save = $(this).find('.mlopt-btn-save');
		if (!$save.length) return;
		e.preventDefault();
		$save.trigger('click');
	});

	// === SAVE MODULE ===
	$(document).on('click', '.mlopt-btn-save', function(){
		const $btn = $(this);
		const $form = $btn.closest('form');
		const module = $btn.data('save') || $form.data('module');
		const $status = $form.find('.mlopt-save-status');
		const problem = module === 'script_manager' ? ruleProblem() : '';
		if (problem) { setStatus($status, problem, 'error'); return; }
		$btn.prop('disabled', true);
		setStatus($status, strings.saving || 'Salvando...');

		const payload = readForm($form, module);

		mloptAjax('ml_optimize_pro_save_module', { module: module, payload: JSON.stringify(payload) })
			.done(function(r){
				if (r && r.success) {
					setStatus($status, strings.saved || 'Salvo', 'success');
				} else {
					setStatus($status, (r && r.data && r.data.message) || strings.error || 'Erro', 'error');
				}
			})
			.fail(function(){
				setStatus($status, strings.error || 'Erro', 'error');
			})
			.always(function(){
				$btn.prop('disabled', false);
			});
	});

	// === QUICK ACTIONS ===
	$(document).on('click', '.mlopt-btn[data-action]', function(){
		const $btn = $(this);
		const action = $btn.data('action');
		$btn.prop('disabled', true);
		switch (action) {
			case 'purge-cache':
				if (!confirm(strings.confirmPurge)) { $btn.prop('disabled', false); return; }
				mloptAjax('ml_optimize_pro_purge_cache').always(function(r){
					$btn.prop('disabled', false);
					if (r && r.success) {
						setLabel($btn, fill(strings.purged, r.data && r.data.purged ? r.data.purged : 0));
					}
				});
				break;
			case 'run-db':
				// Na aba Banco de dados vale o que está marcado na tela: salva primeiro, limpa depois.
				const $db = $btn.closest('form[data-module="database"]');
				const items = $db.length ? $db.find('.mlopt-field-toggle').has('input[name^="db_cleanup_"]:checked').not(':has([name="db_cleanup_enabled"],[name="db_cleanup_optimize"])').map(function(){
					return $(this).find('.mlopt-field-label').text().toLowerCase();
				}).get() : strings.dbItems;
				const compact = $db.length && $db.find('[name="db_cleanup_optimize"]').is(':checked');
				if (!items.length && !compact) { $btn.prop('disabled', false); setLabel($btn, strings.dbNothing); return; }
				if (items.length && !confirm(fill(strings.confirmDb, items.join(', ')))) { $btn.prop('disabled', false); return; }
				setLabel($btn, fill(strings.dbWorking, 0));
				if (!$db.length) { cleanDb($btn, 0, 0); break; }
				mloptAjax('ml_optimize_pro_save_module', { module: 'database', payload: JSON.stringify(readForm($db, 'database')) }).done(function(r){
					if (r && r.success) { cleanDb($btn, 0, 0); return; }
					$btn.prop('disabled', false);
					setLabel($btn, strings.error);
				}).fail(function(){
					$btn.prop('disabled', false);
					setLabel($btn, strings.error);
				});
				break;
			case 'check-update':
				mloptAjax('ml_optimize_pro_check_update').always(function(r){
					$btn.prop('disabled', false);
					if (r && r.success) {
						setLabel($btn, fill(strings.updateFound, (r.data.release && r.data.release.tag_name) || ''));
					} else {
						setLabel($btn, strings.updateNone);
					}
				});
				break;
			case 'reset-settings':
				if (!confirm(strings.confirmReset)) { $btn.prop('disabled', false); return; }
				mloptAjax('ml_optimize_pro_reset_settings').always(function(r){
					$btn.prop('disabled', false);
					if (r && r.success) location.reload();
				});
				break;
			case 'export-settings':
				mloptAjax('ml_optimize_pro_export_settings').always(function(r){
					$btn.prop('disabled', false);
					if (r && r.success && r.data && r.data.json) {
						const blob = new Blob([r.data.json], { type: 'application/json' });
						const url = URL.createObjectURL(blob);
						const a = document.createElement('a');
						a.href = url;
						a.download = 'ml-optimize-pro-configuracoes.json';
						a.click();
						URL.revokeObjectURL(url);
					}
				});
				break;
			case 'import-settings':
				const inp = document.createElement('input');
				inp.type = 'file';
				inp.accept = 'application/json';
				inp.onchange = function(){
					const file = inp.files[0];
					if (!file) { $btn.prop('disabled', false); return; }
					const rdr = new FileReader();
					rdr.onload = function(){
						mloptAjax('ml_optimize_pro_import_settings', { json: rdr.result })
							.always(function(r2){
								$btn.prop('disabled', false);
								if (r2 && r2.success) location.reload();
							});
					};
					rdr.readAsText(file);
				};
				inp.click();
				break;
			case 'clear-logs':
				mloptAjax('ml_optimize_pro_clear_logs').always(function(r){
					$btn.prop('disabled', false);
					if (r && r.success) location.reload();
				});
				break;
			case 'apply-browser-cache':
				mloptAjax('ml_optimize_pro_apply_browser_cache').always(function(r){
					$btn.prop('disabled', false);
					if (r && r.success) setLabel($btn, strings.rulesApplied);
				});
				break;
		}
	});

	// === SCRIPT MANAGER RULES ===
	const $rules = $('#mlopt-rules');
	function ruleTemplate(idx, rule) {
		rule = rule || { scope: 'everywhere', handles: '', type: 'all', device: 'all', note: '' };
		return '' +
		'<div class="mlopt-rule" data-idx="' + idx + '">' +
			'<select class="mlopt-rule-scope" data-k="scope">' +
				'<option value="everywhere">Em toda parte</option>' +
				'<option value="current">Páginas e posts escolhidos</option>' +
				'<option value="post_type">Por tipo de conteúdo</option>' +
				'<option value="archive">Listas e categorias</option>' +
				'<option value="front_page">Página inicial</option>' +
				'<option value="blog">Página do blog</option>' +
				'<option value="search">Busca</option>' +
				'<option value="404">Página não encontrada</option>' +
			'</select>' +
			'<div class="mlopt-rule-target" hidden></div>' +
			'<input type="text" class="mlopt-rule-handles" placeholder="nome1, nome2, /trecho/" data-k="handles" />' +
			'<select class="mlopt-rule-type" data-k="type">' +
				'<option value="all">Script e CSS</option>' +
				'<option value="script">Só script</option>' +
				'<option value="style">Só CSS</option>' +
			'</select>' +
			'<select class="mlopt-rule-device" data-k="device">' +
				'<option value="all">Todos os aparelhos</option>' +
				'<option value="desktop">Só computador</option>' +
				'<option value="mobile">Só celular</option>' +
			'</select>' +
			'<input type="text" class="mlopt-rule-full" placeholder="Nota (opcional)" data-k="note" />' +
			'<div class="mlopt-rule-actions">' +
				'<button type="button" class="button mlopt-rule-del">Remover</button>' +
			'</div>' +
		'</div>';
	}
	// Alvo da regra: páginas escolhidas pelo título ou tipos de conteúdo.
	function chip(id, label) {
		return $('<span class="mlopt-chip">').attr('data-id', id).text(label)
			.append($('<button type="button" class="mlopt-chip-del">').attr('aria-label', strings.ruleRemove + ': ' + label).text('×'));
	}
	function renderTarget($r, ids, types) {
		const $t = $r.find('.mlopt-rule-target').empty();
		const scope = $r.find('[data-k="scope"]').val();
		$t.prop('hidden', scope !== 'current' && scope !== 'post_type');
		if (scope === 'current') {
			const $chips = $('<div class="mlopt-chips">');
			ids.forEach(function(id){ $chips.append(chip(id, (window.mloptRuleTitles || {})[id] || '#' + id)); });
			$t.append($('<input type="text" class="mlopt-rule-search" autocomplete="off">').attr({ placeholder: strings.ruleSearch, 'aria-label': strings.ruleSearch }), $('<div class="mlopt-rule-results" hidden>'), $chips);
		} else if (scope === 'post_type') {
			const $list = $('<div class="mlopt-rule-types">');
			Object.keys(window.mloptPostTypes || {}).forEach(function(k){
				$list.append($('<label>').append($('<input type="checkbox">').val(k).prop('checked', types.indexOf(k) !== -1), document.createTextNode(' ' + window.mloptPostTypes[k])));
			});
			$t.append($list);
		}
	}
	function readTarget($r) {
		return {
			ids: $r.find('.mlopt-chip').map(function(){ return parseInt($(this).attr('data-id'), 10); }).get(),
			post_types: $r.find('.mlopt-rule-types input:checked').map(function(){ return this.value; }).get()
		};
	}
	$(document).on('change', '.mlopt-rule-scope', function(){ renderTarget($(this).closest('.mlopt-rule'), [], []); });
	$(document).on('click', '.mlopt-chip-del', function(){ $(this).closest('.mlopt-chip').remove(); });
	$(document).on('keydown', '.mlopt-rule-search', function(e){ if (e.key === 'Enter') e.preventDefault(); });
	let searchTimer = 0, searchTurn = 0;
	$(document).on('input focus', '.mlopt-rule-search', function(){
		const $in = $(this), $res = $in.siblings('.mlopt-rule-results'), turn = ++searchTurn;
		clearTimeout(searchTimer);
		searchTimer = setTimeout(function(){
			mloptAjax('ml_optimize_pro_find_posts', { term: $in.val() }).done(function(r){
				if (turn !== searchTurn) return;
				const posts = (r && r.success && r.data.posts) || [];
				$res.empty().prop('hidden', false);
				posts.forEach(function(x){ $res.append($('<button type="button" class="mlopt-rule-pick">').attr('data-id', x.id).text(x.label)); });
				if (!posts.length) $res.append($('<p>').text(strings.ruleNoResult));
			});
		}, 250);
	});
	$(document).on('click', '.mlopt-rule-pick', function(){
		const $t = $(this).closest('.mlopt-rule-target'), id = $(this).attr('data-id');
		if (!$t.find('.mlopt-chip[data-id="' + id + '"]').length) $t.find('.mlopt-chips').append(chip(id, $(this).text()));
		$t.find('.mlopt-rule-results').prop('hidden', true);
		$t.find('.mlopt-rule-search').val('');
	});
	$(document).on('click', function(e){
		if (!$(e.target).closest('.mlopt-rule-target').length) { searchTurn++; $('.mlopt-rule-results').prop('hidden', true); }
	});
	// Regra pela metade não é salva em silêncio: mostra qual é e o que falta.
	function ruleProblem() {
		let problem = '';
		$rules.children('.mlopt-rule').removeClass('is-incomplete').each(function(){
			const $r = $(this), scope = $r.find('[data-k="scope"]').val(), t = readTarget($r);
			const noTarget = (scope === 'current' && !t.ids.length) || (scope === 'post_type' && !t.post_types.length);
			const noHandle = !$r.find('[data-k="handles"]').val().trim();
			if (noTarget || noHandle) {
				$r.addClass('is-incomplete');
				problem = problem || (noTarget ? strings.rulePick : strings.ruleHandles);
			}
		});
		return problem;
	}

	function collectRules() {
		const out = [];
		$rules.children('.mlopt-rule').each(function(){
			const $r = $(this);
			const rule = {};
			$r.find('[data-k]').each(function(){
				const k = $(this).data('k');
				let v = $(this).val();
				if (k === 'handles' && typeof v === 'string') {
					v = v.split(',').map(function(s){ return s.trim(); }).filter(Boolean);
				}
				rule[k] = v;
			});
			if (rule.handles && rule.handles.length) out.push(Object.assign(rule, readTarget($r)));
		});
		return out;
	}
	$(document).on('click', '#mlopt-add-rule', function(){
		const idx = $rules.children('.mlopt-rule').length;
		$rules.append(ruleTemplate(idx, null));
	});
	$(document).on('click', '.mlopt-rule-del', function(){
		if (!confirm(strings.confirmDelete)) return;
		$(this).closest('.mlopt-rule').remove();
	});

	// Init rules from window.mloptRules
	if (window.mloptRules && Array.isArray(window.mloptRules)) {
		window.mloptRules.forEach(function(r, i){
			$rules.append(ruleTemplate(i, r));
			const $r = $rules.children().last();
			$r.find('[data-k="scope"]').val(r.scope || 'everywhere');
			$r.find('[data-k="handles"]').val((r.handles || []).join(', '));
			$r.find('[data-k="type"]').val(r.type || 'all');
			$r.find('[data-k="device"]').val(r.device || 'all');
			$r.find('[data-k="note"]').val(r.note || '');
			renderTarget($r, r.ids || [], r.post_types || []);
		});
	}
})(jQuery);
