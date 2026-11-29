/*
 * STP branching-flow validator — draft for stp-game-package-1.2
 * Pure client-side helper. Server-side PHP validation is still authoritative.
 * Exposes window.STPFlowValidator.validateFlow(flow) and CommonJS exports.
 */
(function (root, factory) {
	'use strict';
	var api = factory();
	if (typeof module === 'object' && module.exports) module.exports = api;
	if (root) root.STPFlowValidator = api;
}(typeof globalThis !== 'undefined' ? globalThis : this, function () {
	'use strict';

	var MAX_NODES = 500;
	var MAX_EDGES = 5000;
	var ID_RE = /^[a-z][a-z0-9_-]{0,63}$/;
	var LINEAR_TYPES = {
		dialogue: true,
		quran_card: true,
		reflection: true
	};

	function isObject(value) {
		return value !== null && typeof value === 'object' && !Array.isArray(value);
	}

	function hasOwn(object, key) {
		return Object.prototype.hasOwnProperty.call(object, key);
	}

	function makeIssue(code, path, message) {
		return { severity: 'error', code: code, path: path, message: message };
	}

	function validId(value) {
		return typeof value === 'string' && ID_RE.test(value);
	}

	function valueMatchesVariable(variable, value) {
		if (!variable) return false;
		if (variable.type === 'boolean') return typeof value === 'boolean';
		if (variable.type === 'integer') {
			return Number.isInteger(value) && Number.isInteger(variable.min) && Number.isInteger(variable.max)
				&& value >= variable.min && value <= variable.max;
		}
		if (variable.type === 'enum') {
			return typeof value === 'string' && Array.isArray(variable.values) && variable.values.indexOf(value) !== -1;
		}
		return false;
	}

	function validateFlow(flow) {
		var issues = [];
		function report(code, path, message) {
			issues.push(makeIssue(code, path, message));
		}

		if (!isObject(flow)) {
			report('flow_not_object', 'flow', 'ساختار flow باید یک شیء باشد.');
			return { valid: false, issues: issues, nodeCount: 0, edgeCount: 0 };
		}
		if (!Array.isArray(flow.nodes) || flow.nodes.length === 0) {
			report('nodes_missing', 'flow.nodes', 'گراف دست‌کم به یک گره نیاز دارد.');
			return { valid: false, issues: issues, nodeCount: 0, edgeCount: 0 };
		}
		if (flow.nodes.length > MAX_NODES) {
			report('node_limit', 'flow.nodes', 'تعداد گره‌ها از سقف مجاز ' + MAX_NODES + ' بیشتر است.');
			return { valid: false, issues: issues, nodeCount: flow.nodes.length, edgeCount: 0 };
		}

		var nodeById = Object.create(null);
		var outgoing = Object.create(null);
		var incoming = Object.create(null);
		var nodeIds = [];
		var edgeCount = 0;
		var supportedTypes = Object.assign({ choice: true, router: true, ending: true }, LINEAR_TYPES);

		flow.nodes.forEach(function (node, index) {
			var base = 'flow.nodes[' + index + ']';
			if (!isObject(node)) {
				report('node_not_object', base, 'هر گره باید یک شیء معتبر باشد.');
				return;
			}
			if (!validId(node.id)) {
				report('invalid_node_id', base + '.id', 'شناسه باید با حرف کوچک لاتین شروع شود و فقط حروف، عدد، خط تیره یا زیرخط داشته باشد.');
			} else if (hasOwn(nodeById, node.id)) {
				report('duplicate_node_id', base + '.id', 'شناسهٔ گره تکراری است: ' + node.id);
			} else {
				nodeById[node.id] = node;
				nodeIds.push(node.id);
			}
			if (typeof node.type !== 'string' || !supportedTypes[node.type]) {
				report('unsupported_node_type', base + '.type', 'نوع گره در قرارداد 1.2 پشتیبانی نمی‌شود.');
			}
		});

		if (!validId(flow.start_node_id) || !hasOwn(nodeById, flow.start_node_id)) {
			report('start_node_missing', 'flow.start_node_id', 'گرهٔ شروع باید به یک گرهٔ موجود اشاره کند.');
		}
		if (nodeById[flow.start_node_id] && nodeById[flow.start_node_id].type === 'ending') {
			report('start_is_ending', 'flow.start_node_id', 'گرهٔ شروع نمی‌تواند یک پایان باشد.');
		}

		var variables = Object.create(null);
		if (!Array.isArray(flow.variables)) {
			report('variables_not_array', 'flow.variables', 'متغیرهای گراف باید به‌صورت فهرست تعریف شوند.');
		} else {
			if (flow.variables.length > 12) report('variable_limit', 'flow.variables', 'تعداد متغیرها از سقف 12 بیشتر است.');
			flow.variables.forEach(function (variable, index) {
				var path = 'flow.variables[' + index + ']';
				if (!isObject(variable) || !validId(variable.key)) {
					report('invalid_variable', path, 'تعریف متغیر یا کلید آن معتبر نیست.');
					return;
				}
				if (hasOwn(variables, variable.key)) {
					report('duplicate_variable', path + '.key', 'کلید متغیر تکراری است: ' + variable.key);
					return;
				}
				variables[variable.key] = variable;
				if (!valueMatchesVariable(variable, variable.initial)) {
					report('invalid_variable_initial', path + '.initial', 'مقدار اولیه با نوع یا دامنهٔ متغیر سازگار نیست.');
				}
				if (variable.type === 'enum' && (!Array.isArray(variable.values) || variable.values.length < 2 || variable.values.length > 12 || new Set(variable.values).size !== variable.values.length)) {
					report('invalid_enum_values', path + '.values', 'مقادیر enum باید یکتا و بین 2 تا 12 مورد باشند.');
				}
				if (variable.type === 'integer' && (!Number.isInteger(variable.min) || !Number.isInteger(variable.max) || variable.min > variable.max)) {
					report('invalid_integer_bounds', path, 'دامنهٔ متغیر integer معتبر نیست.');
				}
				if (['boolean', 'integer', 'enum'].indexOf(variable.type) === -1) {
					report('unsupported_variable_type', path + '.type', 'نوع متغیر فقط می‌تواند boolean، integer یا enum باشد.');
				}
			});
		}

		function addEdge(sourceId, targetId, path, label) {
			outgoing[sourceId] = outgoing[sourceId] || [];
			var targetKey = typeof targetId === 'string' ? targetId : '';
			var edge = { from: sourceId, to: targetKey, path: path, label: label || '' };
			outgoing[sourceId].push(edge);
			edgeCount += 1;
			if (!validId(targetId) || !hasOwn(nodeById, targetId)) {
				report('missing_target', path, 'مقصد به گرهٔ موجودی اشاره نمی‌کند: ' + String(targetId));
			} else {
				incoming[targetKey] = incoming[targetKey] || [];
				incoming[targetKey].push(sourceId);
			}
		}

		flow.nodes.forEach(function (node, index) {
			if (!isObject(node) || !validId(node.id) || !hasOwn(nodeById, node.id) || nodeById[node.id] !== node) return;
			var base = 'flow.nodes[' + node.id + ']';
			outgoing[node.id] = [];

			if (node.type === 'ending') {
				if (hasOwn(node, 'next_node_id') || hasOwn(node, 'choices') || hasOwn(node, 'routes')) {
					report('ending_has_outgoing', base, 'گرهٔ ending نباید مسیر خروجی داشته باشد.');
				}
				return;
			}

			if (node.type === 'choice') {
				if (!Array.isArray(node.choices) || node.choices.length < 2) {
					report('choice_needs_options', base + '.choices', 'گرهٔ choice باید دست‌کم دو گزینه داشته باشد.');
					return;
				}
				if (node.choices.length > 16) report('choice_limit', base + '.choices', 'گرهٔ choice حداکثر می‌تواند 16 گزینه داشته باشد.');
				var choiceIds = Object.create(null);
				node.choices.forEach(function (choice, choiceIndex) {
					var path = base + '.choices[' + choiceIndex + ']';
					if (!isObject(choice)) {
						report('choice_not_object', path, 'گزینه باید یک شیء باشد.');
						return;
					}
					if (!validId(choice.id)) report('invalid_choice_id', path + '.id', 'شناسهٔ گزینه معتبر نیست.');
					else if (hasOwn(choiceIds, choice.id)) report('duplicate_choice_id', path + '.id', 'شناسهٔ گزینه در همین گره تکراری است.');
					else choiceIds[choice.id] = true;
					addEdge(node.id, choice.target_node_id, path + '.target_node_id', choice.label_fa);
					var effects = choice.effects === undefined || choice.effects === null ? [] : choice.effects;
					if (!Array.isArray(effects)) {
						report('unsupported_effect', path + '.effects', 'فهرست اثرها معتبر نیست.');
						return;
					}
					if (effects.length > 8) report('effect_limit', path + '.effects', 'هر گزینه حداکثر می‌تواند 8 اثر داشته باشد.');
					effects.forEach(function (effect, effectIndex) {
						var effectPath = path + '.effects[' + effectIndex + ']';
						if (!isObject(effect) || effect.op !== 'set') {
							report('unsupported_effect', effectPath, 'در نسخهٔ 1.2 فقط اثر set مجاز است.');
							return;
						}
						var variable = variables[effect.var];
					if (!variable) report('effect_variable_missing', effectPath + '.var', 'متغیر این اثر تعریف نشده است.');
					else if (!valueMatchesVariable(variable, effect.value)) report('effect_type_mismatch', effectPath + '.value', 'مقدار اثر با نوع یا دامنهٔ متغیر سازگار نیست.');
					});
				});

				/* ── تایمر (فیلد اختیاری ۱٫۲) ──────────────────────────
				 * قاعده: تایمر بدون مسیر پیش‌فرض ممنوع است. چرا: اگر وقت تمام
				 * شود و پیش‌فرضی نباشد، بازی باید «حدس بزند» — و سقوط پنهان
				 * بدتر از خطای صریح است. */
				var hasTimer = false;
				node.choices.forEach(function (choice, ci) {
					if (!isObject(choice) || !hasOwn(choice, 'timer_sec')) return;
					var tPath = base + '.choices[' + ci + '].timer_sec';
					var t = choice.timer_sec;
					if (typeof t !== 'number' || !isFinite(t) || Math.floor(t) !== t || t < 1 || t > 60) {
						report('invalid_timer', tPath, 'timer_sec باید عددی صحیح بین ۱ و ۶۰ ثانیه باشد.');
						return;
					}
					hasTimer = true;
				});
				if (hasTimer && !validId(node.default_choice_id)) {
					report('timer_without_default', base + '.default_choice_id',
						'تایمر بدون مسیر پیش‌فرض تعریف شده — default_choice_id لازم است.');
				} else if (hasOwn(node, 'default_choice_id')) {
					if (!validId(node.default_choice_id)) {
						report('invalid_default_choice_id', base + '.default_choice_id', 'شناسهٔ گزینهٔ پیش‌فرض معتبر نیست.');
					} else if (!hasOwn(choiceIds, node.default_choice_id)) {
						report('default_choice_id_missing', base + '.default_choice_id',
							'گزینهٔ پیش‌فرض در فهرست گزینه‌های همین گره نیست.');
					}
				}
				return;
			}

			if (node.type === 'router') {
				if (!Array.isArray(node.routes) || node.routes.length < 2) {
					report('router_needs_routes', base + '.routes', 'router باید دست‌کم یک شرط و یک مقصد پیش‌فرض داشته باشد.');
					return;
				}
				if (node.routes.length > 13) report('router_limit', base + '.routes', 'router حداکثر می‌تواند 13 مسیر داشته باشد.');
				var defaultIndexes = [];
				node.routes.forEach(function (route, routeIndex) {
					var path = base + '.routes[' + routeIndex + ']';
					if (!isObject(route)) {
						report('route_not_object', path, 'هر route باید یک شیء باشد.');
						return;
					}
					if (route.default === true) defaultIndexes.push(routeIndex);
					if (route.default === true && route.when) report('route_shape_invalid', path, 'route نمی‌تواند هم‌زمان default و شرط‌دار باشد.');
					if (route.default !== true) {
						var condition = route.when;
					if (!isObject(condition) || condition.op !== 'eq') {
							report('condition_invalid', path + '.when', 'در نسخهٔ 1.2 شرط باید با عملگر eq تعریف شود.');
						} else {
						var variable = variables[condition.var];
						if (!variable) report('condition_variable_missing', path + '.when.var', 'متغیر شرط تعریف نشده است.');
						else if (!valueMatchesVariable(variable, condition.value)) report('condition_type_mismatch', path + '.when.value', 'مقدار شرط با نوع یا دامنهٔ متغیر سازگار نیست.');
					}
					}
					addEdge(node.id, route.target_node_id, path + '.target_node_id', route.default === true ? 'در غیر این صورت' : 'شرط');
				});
				if (defaultIndexes.length !== 1) report('router_default_count', base + '.routes', 'router باید دقیقاً یک route پیش‌فرض داشته باشد.');
				else if (defaultIndexes[0] !== node.routes.length - 1) report('router_default_not_last', base + '.routes[' + defaultIndexes[0] + ']', 'route پیش‌فرض باید آخرین route باشد.');
				return;
			}

			if (LINEAR_TYPES[node.type]) {
				if (node.type === 'dialogue' && (!Array.isArray(node.lines) || node.lines.length < 1 || node.lines.length > 40)) {
					report('dialogue_line_limit', base + '.lines', 'dialogue باید بین 1 تا 40 خط داشته باشد.');
				}
				if (!hasOwn(node, 'next_node_id')) {
					report('next_target_missing', base + '.next_node_id', 'این گره باید مقصد بعدی مشخصی داشته باشد.');
				} else {
					addEdge(node.id, node.next_node_id, base + '.next_node_id', 'ادامه');
				}
			}
		});

		if (edgeCount > MAX_EDGES) report('edge_limit', 'flow.nodes', 'تعداد انتقال‌ها از سقف مجاز ' + MAX_EDGES + ' بیشتر است.');
		if (!nodeIds.some(function (id) { return nodeById[id].type === 'ending'; })) {
			report('ending_missing', 'flow.nodes', 'گراف باید دست‌کم یک گرهٔ ending داشته باشد.');
		}

		var startId = flow.start_node_id;
		var reachable = Object.create(null);
		if (validId(startId) && hasOwn(nodeById, startId)) {
			var queue = [startId];
			reachable[startId] = true;
			for (var q = 0; q < queue.length; q += 1) {
				var current = queue[q];
				(outgoing[current] || []).forEach(function (edge) {
					if (hasOwn(nodeById, edge.to) && !reachable[edge.to]) {
						reachable[edge.to] = true;
						queue.push(edge.to);
					}
				});
			}
		}
		nodeIds.forEach(function (id) {
			if (!reachable[id]) report('unreachable_node', 'flow.nodes[' + id + ']', 'این گره از گرهٔ شروع قابل‌دسترسی نیست.');
		});

		var colors = Object.create(null);
		var hasCycle = false;
		var cycleWitness = null;
		var cycleSourceId = null;
		for (var rootIndex = 0; rootIndex < nodeIds.length && !hasCycle; rootIndex += 1) {
			var rootId = nodeIds[rootIndex];
			if (colors[rootId]) continue;
			var pathStack = [rootId];
			var dfsStack = [{ id: rootId, next: 0 }];
			colors[rootId] = 1;
			while (dfsStack.length && !hasCycle) {
				var frameIndex = dfsStack.length - 1;
				var currentId = dfsStack[frameIndex].id;
				var currentEdges = outgoing[currentId] || [];
				if (dfsStack[frameIndex].next >= currentEdges.length) {
					dfsStack.pop();
					pathStack.pop();
					colors[currentId] = 2;
					continue;
				}
				var edge = currentEdges[dfsStack[frameIndex].next];
				dfsStack[frameIndex].next += 1;
				if (!hasOwn(nodeById, edge.to)) continue;
				if (!colors[edge.to]) {
					colors[edge.to] = 1;
					pathStack.push(edge.to);
					dfsStack.push({ id: edge.to, next: 0 });
				} else if (colors[edge.to] === 1) {
					hasCycle = true;
					cycleSourceId = currentId;
					var cycleStart = pathStack.lastIndexOf(edge.to);
					cycleWitness = pathStack.slice(cycleStart < 0 ? 0 : cycleStart).concat([edge.to]);
				}
			}
		}
		if (hasCycle) {
			report('cycle_detected', 'flow.nodes[' + cycleSourceId + ']', 'چرخهٔ داستانی در مسیر ' + cycleWitness.join(' → ') + ' دیده شد؛ نسخهٔ 1.2 چرخه را نمی‌پذیرد.');
		}

		nodeIds.forEach(function (id) {
			var node = nodeById[id];
			if (node.type !== 'ending' && (outgoing[id] || []).length === 0) {
				report('dead_end', 'flow.nodes[' + id + ']', 'این گره پایان نیست و هیچ مسیر خروجی ندارد.');
			}
		});

		if (!hasCycle && validId(startId) && hasOwn(nodeById, startId)) {
			// Reverse fixed-point: a non-ending node is safe only after every
			// outgoing edge reaches a node already known to terminate.
			// Iterative O(V+E), with no JavaScript recursion/call-stack growth.
			var remaining = Object.create(null);
			var terminates = Object.create(null);
			var terminalQueue = [];
			for (var terminalIndex = 0; terminalIndex < nodeIds.length; terminalIndex += 1) {
				var terminalId = nodeIds[terminalIndex];
				if (nodeById[terminalId].type === 'ending') {
					terminates[terminalId] = true;
					terminalQueue.push(terminalId);
				} else {
					remaining[terminalId] = (outgoing[terminalId] || []).length;
				}
			}
			for (var terminalHead = 0; terminalHead < terminalQueue.length; terminalHead += 1) {
				var safeTarget = terminalQueue[terminalHead];
				var parents = incoming[safeTarget] || [];
				for (var parentIndex = 0; parentIndex < parents.length; parentIndex += 1) {
					var parentId = parents[parentIndex];
					if (terminates[parentId] || !hasOwn(remaining, parentId)) continue;
					remaining[parentId] -= 1;
					if (remaining[parentId] === 0) {
						terminates[parentId] = true;
						terminalQueue.push(parentId);
					}
				}
			}
			if (!terminates[startId]) {
				report('non_terminating_path', 'flow.start_node_id', 'دست‌کم یک مسیر از شروع به پایان معتبر نمی‌رسد؛ مسیرهای choice و route پیش‌فرض را هم بررسی کن.');
			}
		}

		return {
			valid: issues.length === 0,
			issues: issues,
			nodeCount: nodeIds.length,
			edgeCount: edgeCount
		};
	}

	return { validateFlow: validateFlow };
}));
