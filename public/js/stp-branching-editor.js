(function () {
  'use strict';
  var host = document.getElementById('stp-branching-editor');
  if (!host) return;
  var MAX_NODES = 500, MAX_EDGES = 5000, MAX_BYTES = 4 * 1024 * 1024;
  var TYPE_LABELS = { dialogue:'گفت‌وگو', choice:'انتخاب شاخه‌ای', router:'مسیر شرطی', quran_card:'کارت آیه', reflection:'تأمل', ending:'پایان' };
  var TYPE_ICONS = { dialogue:'💬', choice:'🔀', router:'🧭', quran_card:'📖', reflection:'✍️', ending:'🏁' };
  function esc(value) { return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'})[c]; }); }
  function makeDefaultPackage() {
    var nodes = [
      { id:'intro', type:'dialogue', lines:[{speaker:'راوی',text:'در یک موقعیت روزمره، دو راه متفاوت پیش روی توست. هر انتخاب می‌تواند مسیر داستان را عوض کند.'}], next_node_id:'choice' },
      { id:'choice', type:'choice', prompt_fa:'برای ادامهٔ این موقعیت کدام راه را انتخاب می‌کنی؟', choices:[
        {id:'ask_help',label_fa:'از یک بزرگسال قابل اعتماد کمک می‌گیرم',feedback_fa:'این انتخاب یک مسیر را باز می‌کند.',target_node_id:'path_help',effects:[]},
        {id:'talk_first',label_fa:'اول با احترام گفت‌وگو می‌کنم',feedback_fa:'این انتخاب مسیر دیگری را باز می‌کند.',target_node_id:'path_talk',effects:[]}
      ] },
      { id:'path_help', type:'dialogue', lines:[{speaker:'مربی',text:'در این مسیر، کمک‌گرفتن فرصت می‌دهد با آرامش راهی امن پیدا کنید.'}], next_node_id:'quran' },
      { id:'path_talk', type:'dialogue', lines:[{speaker:'دوست',text:'در این مسیر، گفت‌وگوی محترمانه کمک می‌کند احساس و نیاز دیگران را بشناسیم.'}], next_node_id:'quran' },
      { id:'quran', type:'quran_card', anchor_ref:'quran_anchor', next_node_id:'reflection' },
      { id:'reflection', type:'reflection', reflection_ref:'reflection', next_node_id:'ending' },
      { id:'ending', type:'ending', text_fa:'داستان به پایان رسید. دربارهٔ انتخابی که کردی و راهی که در زندگی واقعی به کار می‌بری فکر کن.' }
    ];
    return {
      schema_version:'stp-game-package-1.2', title_fa:'روایت شاخه‌ای تازه', lesson_title_fa:'عنوان درس را وارد کنید', age_group:'7-9', ethical_concept_fa:'مفهوم اخلاقی را وارد کنید', behavioral_outcome_fa:'رفتار قابل مشاهده را وارد کنید', review_status:'human_review_required',
      quran_anchor:{arabic:'[متن عربی پس از بررسی منبع معتبر تکمیل شود]',translation_fa:'[ترجمهٔ معتبر پس از بررسی انسانی تکمیل شود]',reference:'[سوره و شمارهٔ آیه پس از تطبیق منبع تکمیل شود]',connection_fa:'[ارتباط آیه با داستان را توضیح دهید]',review_status:'human_review_required'},
      flow:{start_node_id:'intro',variables:[],nodes:nodes,layout:{positions:[]}},
      reflection:{prompt_fa:'اگر دوباره در چنین موقعیتی باشی، چه انتخابی می‌کنی و چرا؟',response_type:'short_text'},
      real_world_action:{instruction_fa:'یک کنش کوچک، امن و اختیاری در زندگی واقعی انجام بده.',evidence_type:'self_report',optional:true},
      skills:[],mentor_evidence_labels_fa:[],parent_summary_template_fa:'دربارهٔ انتخاب‌ها و مسیرهای متفاوت داستان با هم گفت‌وگو کنید.'
    };
  }
  var initial = window.STP_BRANCHING_INITIAL;
  /* ── قالب‌های آماده (مسیر C) ─────────────────────────────────────────────
     قالب‌ها فقط وقتی در دسترس‌اند که درس **موجودِ 1.2 نباشد** (سرور تصمیم
     می‌گیرد و STP_BRANCHING_TEMPLATES را خالی می‌فرستد). پس برای درس موجود،
     این کلیدواژه‌ها خالی‌اند و مسیر کد دقیقاً همان قبلی می‌ماند.
     makeDefaultPackage() دست‌نخورده و همچنان fallback است. */
  var TEMPLATES = (window.STP_BRANCHING_TEMPLATES && typeof window.STP_BRANCHING_TEMPLATES === 'object') ? window.STP_BRANCHING_TEMPLATES : {};
  var TEMPLATE_DEFAULT = String(window.STP_BRANCHING_TEMPLATE_DEFAULT || '');
  function templateKeys() { return Object.keys(TEMPLATES); }
  function hasTemplates() { return templateKeys().length > 0; }
  /* بستهٔ یک قالب را به‌صورت **کپی تازه** می‌دهد. بدون این، ویرایش مربی
     مستقیماً روی دادهٔ قالب می‌نشیند و انتخاب دوبارهٔ همان قالب، ویرایش‌ها را
     نشان می‌دهد (و منبع واحد آلوده می‌شود). */
  function packageForTemplate(key) {
    var source = TEMPLATES[key];
    if (!source) return null;
    var copy = JSON.parse(JSON.stringify(source));
    copy.flow = copy.flow || {};
    copy.flow.layout = copy.flow.layout || {positions:[]};
    copy.flow.layout.positions = Array.isArray(copy.flow.layout.positions) ? copy.flow.layout.positions : [];
    return copy;
  }
  function firstTemplateKey() {
    var keys = templateKeys();
    if (TEMPLATE_DEFAULT && TEMPLATES[TEMPLATE_DEFAULT]) return TEMPLATE_DEFAULT;
    return keys.length ? keys[0] : '';
  }
  // The editor owns this page-local object; avoid a JSON stringify/parse clone that blocks on large packages.
  var pkg = initial && initial.schema_version === 'stp-game-package-1.2' && initial.flow ? initial : makeDefaultPackage();
  pkg.flow.layout = pkg.flow.layout || {positions:[]};
  pkg.flow.layout.positions = Array.isArray(pkg.flow.layout.positions) ? pkg.flow.layout.positions : [];
  /* عکس لحظهٔ بارگذاری — برای تشخیص «دست‌کاری مربی». اگر گراف تغییر کرده باشد،
     بارگذاری قالب اول تأیید صریح می‌گیرد. */
  var pristineSnapshot = JSON.parse(JSON.stringify(pkg));
  var selectedId = pkg.flow.start_node_id;
  var variableJsonError = '';
  host.innerHTML = '<div class="stp-be-help">ویرایش گراف شاخه‌ای واقعی (schema 1.2). سقف این build: <b>۵۰۰ گره، ۵۰۰۰ انتقال، ۱۲ متغیر</b> و payload حداکثر <b>۴ MiB</b>. در گراف بزرگ فقط کارت‌ها و یال‌های نزدیک viewport و گرهٔ انتخاب‌شده رندر می‌شوند؛ با اسکرول، بخش بعدی ساخته می‌شود. مقصدها را با جست‌وجوی شناسه انتخاب کن. مختصات فقط چیدمان ویرایشگرند؛ متن و مسیرهای گراف دادهٔ اجرایی هستند. ذخیره یک revision پیش‌نویس می‌سازد و تأیید ناظر لازم است.</div>' +
    '<div class="stp-be-meta" id="stp-be-meta"></div>' +
    '<details style="margin:8px 0"><summary style="cursor:pointer;font-size:12px;font-weight:700">تنظیم آیه، تأمل و کنش واقعی (برای بستهٔ 1.2 الزامی)</summary><div id="stp-be-supporting"></div></details>' +
    '<div class="stp-be-toolbar" id="stp-be-toolbar"></div>' +
    '<div id="stp-be-validation" aria-live="polite" role="status"></div>' +
    '<div class="stp-be-main"><div class="stp-be-canvas-wrap" id="stp-be-scroll"><div class="stp-be-canvas" id="stp-be-canvas"></div></div><aside class="stp-be-inspector" id="stp-be-inspector" aria-label="ویژگی‌های گره"></aside></div>' +
    '<div class="stp-be-actions"><button type="button" class="stp-c-btn" id="stp-be-save" disabled style="background:#198754">ذخیره به‌عنوان revision پیش‌نویس</button><button type="button" class="stp-c-btn" id="stp-be-preview" disabled style="background:#52616b">پیش‌نمایش محلی</button><span id="stp-be-status" role="status" aria-live="polite" style="font-size:12px"></span></div>' +
    '<iframe class="stp-be-preview" id="stp-be-frame" title="پیش‌نمایش محلی روایت شاخه‌ای؛ هیچ نتیجه‌ای ذخیره نمی‌شود" sandbox="allow-scripts" hidden></iframe>';

  var cardById = new Map();
  var positionsById = new Map();
  var renderedPositions = new Map();
  var showAllEdgeLabels = true;
  var virtualizeEdges = false;
  var edgeRefreshFrame = 0;
  var renderGeneration = 0;
  var edgeLayerGeneration = 0;
  var nodeListElement = null;
  var graphScrollX = 0, graphScrollY = 0;
  function rebuildPositionIndex() {
    positionsById.clear();
    pkg.flow.layout.positions.forEach(function (item) { positionsById.set(item.node_id, item); });
  }
  function findNode(id) { return pkg.flow.nodes.find(function (node) { return node.id === id; }) || null; }
  function refreshNodeSuggestions(query) {
    if(!nodeListElement)return;
    var needle=String(query||'').trim().toLowerCase();
    var matches=pkg.flow.nodes.filter(function(node){return !needle||node.id.toLowerCase().indexOf(needle)!==-1;}).slice(0,30);
    nodeListElement.innerHTML=matches.map(function(node){return '<option value="'+esc(node.id)+'" label="'+esc(node.id+' · '+(TYPE_LABELS[node.type]||node.type))+'"></option>';}).join('');
  }
  function bindNodeSuggestions(element) {
    element.addEventListener('focus',function(){refreshNodeSuggestions(element.value);});
    element.addEventListener('input',function(){refreshNodeSuggestions(element.value);});
  }
  function outgoing(node) {
    if (node.type === 'choice') return (node.choices || []).map(function (item) { return {target:item.target_node_id,label:item.label_fa}; });
    if (node.type === 'router') return (node.routes || []).map(function (item) { return {target:item.target_node_id,label:item.default ? 'پیش‌فرض' : (item.when ? item.when.var + ' = ' + item.when.value : 'شرط')}; });
    return node.next_node_id ? [{target:node.next_node_id,label:'ادامه'}] : [];
  }
  function positionFor(node, index) {
    var saved = positionsById.get(node.id);
    return saved ? {x:saved.x,y:saved.y} : {x:24 + (index % 3) * 270,y:24 + Math.floor(index / 3) * 160};
  }
  function savePosition(id, x, y) {
    var item = positionsById.get(id);
    if (!item) { item = {node_id:id,x:0,y:0}; pkg.flow.layout.positions.push(item); positionsById.set(id,item); }
    item.x = Math.max(0, Math.min(5000, Math.round(x)));
    item.y = Math.max(0, Math.min(5000, Math.round(y)));
  }
  function summaryFor(node) {
    return node.type==='dialogue' ? ((node.lines||[])[0]||{}).text : node.type==='choice' ? node.prompt_fa : node.type==='ending' ? node.text_fa : node.type==='router' ? ((node.routes||[]).length+' مسیر') : node.type==='quran_card'?'کارت آیه':(pkg.reflection||{}).prompt_fa;
  }
  function updateNodeCard(node) {
    var card=cardById.get(node.id); if(!card) return;
    card.classList.toggle('is-selected',selectedId===node.id);
    card.setAttribute('aria-pressed',selectedId===node.id?'true':'false');
    card.setAttribute('aria-label',(TYPE_LABELS[node.type]||node.type)+' '+node.id);
    var idEl=card.querySelector('.stp-be-node-id'), textEl=card.querySelector('.stp-be-node-text'), headLabel=card.querySelector('.stp-be-node-header span:first-child');
    if(idEl) idEl.textContent=node.id;
    if(headLabel) headLabel.textContent=(TYPE_ICONS[node.type]||'◈')+' '+(TYPE_LABELS[node.type]||node.type);
    if(textEl) textEl.textContent=String(summaryFor(node)||'برای ویرایش انتخاب کن');
  }
  function selectNode(id) {
    if(!findNode(id)) return;
    if(selectedId===id) { renderInspector(); return; }
    var previousId=selectedId, previous=cardById.get(previousId); if(previous){previous.classList.remove('is-selected');previous.setAttribute('aria-pressed','false');}
    selectedId=id;
    var current=cardById.get(selectedId); if(current){current.classList.add('is-selected');current.setAttribute('aria-pressed','true');}
    renderInspector();
    refreshEdgesForSources([previousId,id]);
  }
  function collectLayout() {
    var placements=Object.create(null),maxX=800,maxY=360;
    pkg.flow.nodes.forEach(function(node,index){var p=positionFor(node,index);placements[node.id]=p;renderedPositions.set(node.id,p);maxX=Math.max(maxX,p.x+250);maxY=Math.max(maxY,p.y+135);});
    return {placements:placements,width:maxX,height:maxY};
  }
  function applyCanvasSize(canvas,layout) { canvas.style.width=layout.width+'px';canvas.style.height=layout.height+'px'; }
  function makeEdgeGroup(node,placements) {
    var group=document.createElementNS('http://www.w3.org/2000/svg','g');group.setAttribute('data-edge-source',node.id);
    var source=placements[node.id];if(!source)return group;
    outgoing(node).forEach(function(edge,eIndex){
      var dest=placements[edge.target];if(!dest)return;
      var x1=source.x+210,y1=source.y+48+(eIndex*6),x2=dest.x,y2=dest.y+48,bend=Math.max(35,Math.abs(x2-x1)*0.42);
      var path=document.createElementNS('http://www.w3.org/2000/svg','path');
      path.setAttribute('d','M '+x1+' '+y1+' C '+(x1+bend)+' '+y1+', '+(x2-bend)+' '+y2+', '+x2+' '+y2);path.setAttribute('class','stp-be-edge');group.appendChild(path);
      if(edge.label&&(showAllEdgeLabels||node.id===selectedId)){var text=document.createElementNS('http://www.w3.org/2000/svg','text');text.setAttribute('x',String((x1+x2)/2));text.setAttribute('y',String((y1+y2)/2-5));text.setAttribute('class','stp-be-edge-label');text.textContent=String(edge.label).slice(0,40);group.appendChild(text);}
    });
    return group;
  }
  function edgeCountForPackage() {
    var total=0;pkg.flow.nodes.forEach(function(node){if(node.type==='choice')total+=Array.isArray(node.choices)?node.choices.length:0;else if(node.type==='router')total+=Array.isArray(node.routes)?node.routes.length:0;else if(node.next_node_id)total++;});return total;
  }
  function shouldVirtualizeEdges(edgeTotal) {
    return pkg.flow.nodes.length>120||edgeTotal>600;
  }
  function viewportBounds() {
    var left=graphScrollX,top=graphScrollY,margin=320;
    // Scroll offsets are cached from scroll events. Reading DOM geometry during
    // initial render can force a full layout after the editor has changed the DOM.
    var width=Math.min(window.innerWidth||800,1100),height=Math.min(window.innerHeight||520,760);
    return {left:left-margin,top:top-margin,right:left+width+margin,bottom:top+height+margin};
  }
  function shouldRenderEdgeSource(node,placements,virtualized,bounds) {
    if(!virtualized||node.id===selectedId)return true;
    var position=placements[node.id];if(!position)return true;
    bounds=bounds||viewportBounds();if(!bounds)return true;
    return position.x+230>=bounds.left&&position.x<=bounds.right&&position.y+150>=bounds.top&&position.y<=bounds.bottom;
  }
  function createEdgeLayer(canvas,layout,generation,batchSize) {
    var edgeTotal=edgeCountForPackage();
    virtualizeEdges=shouldVirtualizeEdges(edgeTotal);
    showAllEdgeLabels=!virtualizeEdges;
    var svg=document.createElementNS('http://www.w3.org/2000/svg','svg');svg.setAttribute('class','stp-be-edges');
    svg.setAttribute('width',String(layout.width));svg.setAttribute('height',String(layout.height));svg.setAttribute('viewBox','0 0 '+layout.width+' '+layout.height);
    svg.innerHTML='<defs><marker id="stp-be-arrow" markerWidth="10" markerHeight="8" refX="8" refY="4" orient="auto"><path d="M0,0 L8,4 L0,8 Z" fill="#798a98"></path></marker></defs>';
    var edgeGeneration=++edgeLayerGeneration;
    var bounds=virtualizeEdges?viewportBounds():null;
    var sources=pkg.flow.nodes.filter(function(node){return shouldRenderEdgeSource(node,layout.placements,virtualizeEdges,bounds);});
    var previous=canvas.querySelector('svg.stp-be-edges');if(previous)previous.remove();canvas.appendChild(svg);
    function drawBatch(startIndex){
      if(edgeGeneration!==edgeLayerGeneration||(generation!==undefined&&generation!==renderGeneration))return;
      var end=Math.min(sources.length,startIndex+batchSize),fragment=document.createDocumentFragment();
      for(var i=startIndex;i<end;i++)fragment.appendChild(makeEdgeGroup(sources[i],layout.placements));
      svg.appendChild(fragment);
      if(end<sources.length)window.requestAnimationFrame(function(){drawBatch(end);});
    }
    if(batchSize&&sources.length>batchSize)window.requestAnimationFrame(function(){drawBatch(0);});
    else sources.forEach(function(node){svg.appendChild(makeEdgeGroup(node,layout.placements));});
    return svg;
  }
  function refreshEdgesForSources(sourceIds) {
    var canvas=document.getElementById('stp-be-canvas'),svg=canvas&&canvas.querySelector('svg.stp-be-edges');if(!canvas||!svg)return;
    var layout=collectLayout();applyCanvasSize(canvas,layout);
    var nextVirtualize=shouldVirtualizeEdges(edgeCountForPackage());
    if(nextVirtualize!==virtualizeEdges){createEdgeLayer(canvas,layout);return;}
    svg.setAttribute('width',String(layout.width));svg.setAttribute('height',String(layout.height));svg.setAttribute('viewBox','0 0 '+layout.width+' '+layout.height);
    var wanted=new Set(sourceIds),groups=svg.querySelectorAll('g[data-edge-source]');
    groups.forEach(function(group){if(wanted.has(group.getAttribute('data-edge-source')))group.remove();});
    var bounds=virtualizeEdges?viewportBounds():null;
    pkg.flow.nodes.forEach(function(node){if(wanted.has(node.id)&&shouldRenderEdgeSource(node,layout.placements,virtualizeEdges,bounds))svg.appendChild(makeEdgeGroup(node,layout.placements));});
  }
  function refreshIncidentEdges(nodeId) {
    var sources=new Set([nodeId]);
    pkg.flow.nodes.forEach(function(node){if(node.id!==nodeId&&outgoing(node).some(function(edge){return edge.target===nodeId;}))sources.add(node.id);});
    refreshEdgesForSources(sources);
  }
  function createNodeCard(node) {
    var card=document.createElement('article');card.className='stp-be-node';card.dataset.nodeId=node.id;card.tabIndex=0;card.setAttribute('role','button');
    card.innerHTML='<div class="stp-be-node-header" data-drag="1"><span></span><span class="stp-be-node-id"></span></div><div class="stp-be-node-text"></div>';
    card.addEventListener('click',function(){selectNode(card.dataset.nodeId);});
    card.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();selectNode(card.dataset.nodeId);}});
    var handle=card.querySelector('[data-drag]');
    handle.addEventListener('pointerdown',function(e){
      if(e.button!==0)return;e.preventDefault();card.classList.add('is-dragging');var id=card.dataset.nodeId,p=renderedPositions.get(id)||{x:0,y:0},startX=e.clientX,startY=e.clientY,nextX=p.x,nextY=p.y,raf=0;
      if(handle.setPointerCapture)handle.setPointerCapture(e.pointerId);
      function paint(){raf=0;card.style.transform='translate3d('+(nextX-p.x)+'px,'+(nextY-p.y)+'px,0)';}
      function move(ev){nextX=Math.max(0,Math.min(5000,p.x+ev.clientX-startX));nextY=Math.max(0,Math.min(5000,p.y+ev.clientY-startY));if(!raf)raf=window.requestAnimationFrame(paint);}
      function finish(){handle.removeEventListener('pointermove',move);handle.removeEventListener('pointerup',finish);handle.removeEventListener('pointercancel',finish);if(raf){window.cancelAnimationFrame(raf);paint();}card.style.left=Math.round(nextX)+'px';card.style.top=Math.round(nextY)+'px';card.style.transform='';card.classList.remove('is-dragging');savePosition(id,nextX,nextY);renderedPositions.set(id,{x:Math.round(nextX),y:Math.round(nextY)});refreshIncidentEdges(id);updateValidation();}
      handle.addEventListener('pointermove',move);handle.addEventListener('pointerup',finish,{once:true});handle.addEventListener('pointercancel',finish,{once:true});
    });
    return card;
  }
  function renderGraph() {
    var canvas=document.getElementById('stp-be-canvas');if(!canvas)return;
    var generation=++renderGeneration,layout=collectLayout(),live=new Set(),nodes=pkg.flow.nodes,edgeTotal=edgeCountForPackage();
    var large=nodes.length>120||edgeTotal>600,batchSize=large?40:nodes.length;
    virtualizeEdges=large;showAllEdgeLabels=!large;
    var bounds=large?viewportBounds():null;
    applyCanvasSize(canvas,layout);
    var renderedNodes=large?nodes.filter(function(node){return shouldRenderEdgeSource(node,layout.placements,true,bounds);}):nodes;
    var oldSvg=canvas.querySelector('svg.stp-be-edges');if(oldSvg)oldSvg.remove();
    renderedNodes.forEach(function(node){live.add(node.id);});
    cardById.forEach(function(card,id){if(!live.has(id)){card.remove();cardById.delete(id);renderedPositions.delete(id);}});
    function drawCards(startIndex){
      if(generation!==renderGeneration)return;
      var end=Math.min(renderedNodes.length,startIndex+batchSize),fragment=document.createDocumentFragment();
      for(var index=startIndex;index<end;index++){
        var node=renderedNodes[index],card=cardById.get(node.id);
        if(!card){card=createNodeCard(node);cardById.set(node.id,card);fragment.appendChild(card);}
        card.dataset.nodeId=node.id;card.style.left=layout.placements[node.id].x+'px';card.style.top=layout.placements[node.id].y+'px';updateNodeCard(node);
      }
      if(fragment.childNodes.length)canvas.appendChild(fragment);
      if(end<renderedNodes.length)window.requestAnimationFrame(function(){drawCards(end);});
      else createEdgeLayer(canvas,layout,generation,large?2:0);
    }
    if(large)window.requestAnimationFrame(function(){drawCards(0);});else drawCards(0);
  }
  function input(label, key, value, multiline) {
    return '<label class="stp-be-field">'+esc(label)+(multiline?'<textarea data-meta="'+esc(key)+'">'+esc(value)+'</textarea>':'<input data-meta="'+esc(key)+'" value="'+esc(value)+'">')+'</label>';
  }
  function renderMetadata() {
    var box=document.getElementById('stp-be-meta');
    box.innerHTML=input('عنوان بسته','title_fa',pkg.title_fa)+input('عنوان درس','lesson_title_fa',pkg.lesson_title_fa)+input('گروه سنی','age_group',pkg.age_group)+input('مفهوم اخلاقی','ethical_concept_fa',pkg.ethical_concept_fa)+input('رفتار قابل مشاهده','behavioral_outcome_fa',pkg.behavioral_outcome_fa,true)+input('خلاصه برای والد','parent_summary_template_fa',pkg.parent_summary_template_fa,true);
    box.querySelectorAll('[data-meta]').forEach(function(el){el.addEventListener('input',function(){pkg[el.dataset.meta]=el.value;updateValidation();});});
    var support=document.getElementById('stp-be-supporting');
    support.innerHTML=input('متن عربی یا یادداشتِ نیازمند بازبینی','quran.arabic',pkg.quran_anchor.arabic,true)+input('ترجمهٔ فارسی','quran.translation_fa',pkg.quran_anchor.translation_fa,true)+input('مرجع دقیق','quran.reference',pkg.quran_anchor.reference)+input('ارتباط با داستان','quran.connection_fa',pkg.quran_anchor.connection_fa,true)+input('پرسش تأمل','reflection.prompt_fa',pkg.reflection.prompt_fa,true)+input('کنش واقعی (اختیاری)','action.instruction_fa',pkg.real_world_action.instruction_fa,true);
    support.querySelectorAll('[data-meta]').forEach(function(el){el.addEventListener('input',function(){var k=el.dataset.meta.split('.');pkg[k[0]==='quran'?'quran_anchor':k[0]][k[1]]=el.value;updateValidation();});});
  }
  function targetSelect(label,value,handler,sourceId) {
    var html='<label class="stp-be-field">'+esc(label)+'<input data-target list="stp-be-node-list" autocomplete="off" value="'+esc(value||'')+'" placeholder="جست‌وجوی شناسهٔ گره…"><span class="stp-be-small">شناسهٔ مقصد را جست‌وجو یا انتخاب کن.</span></label>';
    return {html:html,bind:function(el){var lastValid=value||'';bindNodeSuggestions(el);el.addEventListener('change',function(){var candidate=el.value.trim();if(!findNode(candidate)){document.getElementById('stp-be-status').textContent='مقصد باید شناسهٔ یکی از گره‌های موجود باشد.';el.value=lastValid;return;}lastValid=candidate;handler(candidate);refreshEdgesForSources([sourceId]);updateValidation();});}};
  }
  function renderInspector() {
    var box=document.getElementById('stp-be-inspector'), node=findNode(selectedId);
    if(!node){box.innerHTML='<h5>گره‌ای انتخاب نشده</h5><p class="stp-be-small">یک گره از canvas انتخاب کن یا گره‌ای تازه بساز.</p>';return;}
    var html='<h5>'+esc(TYPE_ICONS[node.type]+' '+TYPE_LABELS[node.type])+' <span class="stp-be-node-id">'+esc(node.id)+'</span></h5><button type="button" class="stp-c-btn" data-delete style="background:#a94442;font-size:11px;padding:5px 9px">حذف گره</button>';
    html+='<label class="stp-be-field">شناسهٔ گره<input data-node-id value="'+esc(node.id)+'" dir="ltr" maxlength="64"><span class="stp-be-small">تغییر شناسه، مقصدهای متصل را هم به‌روزرسانی می‌کند.</span></label>';
    var binders=[];
    function field(label,key,value,multi){html+=input(label,key,value,multi);}
    function target(label,value,fn){var t=targetSelect(label,value,fn,node.id);html+=t.html;binders.push(t.bind);}
    if(node.type==='dialogue') { field('گفت‌وگو؛ هر خط «گوینده | متن»','lines',(node.lines||[]).map(function(l){return (l.speaker||'')+' | '+l.text;}).join('\n'),true); target('گرهٔ بعدی',node.next_node_id,function(v){node.next_node_id=v;}); }
    if(node.type==='choice'){
      field('پرسش انتخاب','prompt_fa',node.prompt_fa,true);
      html+='<div><b style="font-size:12px">گزینه‌ها</b><div id="stp-be-choices">';
      (node.choices||[]).forEach(function(choice,index){html+='<div class="stp-be-option" data-choice="'+index+'"><div class="stp-be-option-head"><span>گزینهٔ '+(index+1)+'</span><button type="button" data-remove-choice="'+index+'">حذف</button></div><label class="stp-be-field">شناسهٔ گزینه<input data-choice-id="'+index+'" value="'+esc(choice.id)+'" dir="ltr" maxlength="64"></label><label class="stp-be-field">برچسب<input data-choice-label="'+index+'" value="'+esc(choice.label_fa)+'"></label><label class="stp-be-field">بازخورد<textarea data-choice-feedback="'+index+'">'+esc(choice.feedback_fa)+'</textarea></label><label class="stp-be-field">مقصد<input data-choice-target="'+index+'" list="stp-be-node-list" autocomplete="off" value="'+esc(choice.target_node_id)+'" placeholder="جست‌وجوی شناسهٔ گره…"></label></div>';});
      html+='</div><button type="button" class="stp-c-btn" data-add-choice style="font-size:11px;padding:5px 8px">افزودن گزینه</button></div>';
    }
    if(node.type==='router'){
      html+='<p class="stp-be-small">شرط‌ها و مقصد پیش‌فرض به‌شکل JSON قرارداد 1.2 ویرایش می‌شوند؛ مقصد پیش‌فرض باید آخر فهرست باشد.</p>';
      html+='<label class="stp-be-field">مسیرها (JSON)<textarea data-router-routes dir="ltr">'+esc(JSON.stringify(node.routes,null,2))+'</textarea></label>';
      html+='<details><summary>تعریف متغیرهای گراف (JSON؛ حداکثر ۱۲)</summary><label class="stp-be-field">متغیرها<textarea data-flow-vars dir="ltr">'+esc(JSON.stringify(pkg.flow.variables,null,2))+'</textarea></label></details>';
    }
    if(node.type==='quran_card') target('گرهٔ بعدی',node.next_node_id,function(v){node.next_node_id=v;});
    if(node.type==='reflection') target('گرهٔ بعدی',node.next_node_id,function(v){node.next_node_id=v;});
    if(node.type==='ending') field('متن پایان','text_fa',node.text_fa,true);
    box.innerHTML=html;
    box.querySelector('[data-delete]').addEventListener('click',function(){pkg.flow.nodes=pkg.flow.nodes.filter(function(n){return n.id!==node.id;});pkg.flow.layout.positions=pkg.flow.layout.positions.filter(function(p){return p.node_id!==node.id;});rebuildPositionIndex();if(pkg.flow.start_node_id===node.id)pkg.flow.start_node_id=pkg.flow.nodes[0]?pkg.flow.nodes[0].id:'';selectedId=pkg.flow.start_node_id;renderAll();});
    var nodeIdControl=box.querySelector('[data-node-id]');nodeIdControl.addEventListener('change',function(){var oldId=node.id,newId=nodeIdControl.value.trim();if(!/^[a-z][a-z0-9_-]{0,63}$/.test(newId)||pkg.flow.nodes.some(function(n){return n!==node&&n.id===newId;})){document.getElementById('stp-be-status').textContent='شناسه باید یکتا و مطابق ^[a-z][a-z0-9_-]{0,63}$ باشد.';nodeIdControl.value=oldId;return;}if(newId===oldId)return;node.id=newId;if(pkg.flow.start_node_id===oldId)pkg.flow.start_node_id=newId;pkg.flow.nodes.forEach(function(n){if(n.next_node_id===oldId)n.next_node_id=newId;(n.choices||[]).forEach(function(c){if(c.target_node_id===oldId)c.target_node_id=newId;});(n.routes||[]).forEach(function(r){if(r.target_node_id===oldId)r.target_node_id=newId;});});pkg.flow.layout.positions.forEach(function(p){if(p.node_id===oldId)p.node_id=newId;});rebuildPositionIndex();selectedId=newId;renderAll();});
    binders.forEach(function(bind){var el=box.querySelector('[data-target]');if(el)bind(el);});
    box.querySelectorAll('[data-choice-id]').forEach(function(el){el.addEventListener('change',function(){var choice=node.choices[Number(el.dataset.choiceId)],id=el.value.trim();if(!/^[a-z][a-z0-9_-]{0,63}$/.test(id)||node.choices.some(function(c){return c!==choice&&c.id===id;})){document.getElementById('stp-be-status').textContent='شناسهٔ گزینه باید یکتا و با حرف کوچک لاتین آغاز شود.';el.value=choice.id;return;}choice.id=id;updateValidation();});});
    box.querySelectorAll('[data-choice-label]').forEach(function(el){el.addEventListener('input',function(){node.choices[Number(el.dataset.choiceLabel)].label_fa=el.value;refreshEdgesForSources([node.id]);updateValidation();});});
    box.querySelectorAll('[data-choice-feedback]').forEach(function(el){el.addEventListener('input',function(){node.choices[Number(el.dataset.choiceFeedback)].feedback_fa=el.value;updateValidation();});});
    box.querySelectorAll('[data-choice-target]').forEach(function(el){bindNodeSuggestions(el);el.addEventListener('change',function(){var targetId=el.value.trim();if(!findNode(targetId)){document.getElementById('stp-be-status').textContent='مقصد باید شناسهٔ یکی از گره‌های موجود باشد.';el.value=node.choices[Number(el.dataset.choiceTarget)].target_node_id;return;}node.choices[Number(el.dataset.choiceTarget)].target_node_id=targetId;refreshEdgesForSources([node.id]);updateValidation();});});
    box.querySelectorAll('[data-remove-choice]').forEach(function(el){el.addEventListener('click',function(){node.choices.splice(Number(el.dataset.removeChoice),1);renderInspector();refreshEdgesForSources([node.id]);updateValidation();});});
    var prompt=box.querySelector('[data-meta="prompt_fa"]'); if(prompt)prompt.addEventListener('input',function(){node.prompt_fa=prompt.value;updateNodeCard(node);updateValidation();});
    var dialogue=box.querySelector('[data-meta="lines"]'); if(dialogue)dialogue.addEventListener('input',function(){node.lines=dialogue.value.split('\n').filter(Boolean).map(function(line){var i=line.indexOf('|');return i<0?{speaker:'',text:line.trim()}:{speaker:line.slice(0,i).trim(),text:line.slice(i+1).trim()};});updateNodeCard(node);updateValidation();});
    var ending=box.querySelector('[data-meta="text_fa"]'); if(ending)ending.addEventListener('input',function(){node.text_fa=ending.value;updateNodeCard(node);updateValidation();});
    var routes=box.querySelector('[data-router-routes]');if(routes)routes.addEventListener('input',function(){try{node.routes=JSON.parse(routes.value);variableJsonError='';}catch(e){variableJsonError='JSON مسیرها یا متغیرها معتبر نیست.';}updateNodeCard(node);refreshEdgesForSources([node.id]);updateValidation();});
    var vars=box.querySelector('[data-flow-vars]');if(vars)vars.addEventListener('input',function(){try{pkg.flow.variables=JSON.parse(vars.value);variableJsonError='';}catch(e){variableJsonError='JSON مسیرها یا متغیرها معتبر نیست.';}updateValidation();});
    var addChoice=box.querySelector('[data-add-choice]');if(addChoice)addChoice.addEventListener('click',function(){if(node.choices.length>=16)return;var id='option_'+(node.choices.length+1),suffix=2;while(node.choices.some(function(c){return c.id===id;}))id='option_'+(node.choices.length+1)+'_'+suffix++;node.choices.push({id:id,label_fa:'گزینهٔ تازه',feedback_fa:'بازخورد محترمانه را بنویسید.',target_node_id:pkg.flow.nodes.find(function(n){return n.type==='ending';})?.id||pkg.flow.nodes[0].id,effects:[]});renderInspector();refreshEdgesForSources([node.id]);updateValidation();});
  }
  /* ── انتخاب قالب آماده (مسیر C) ─────────────────────────────────────────
     رفتار عمدی: **هرگز بی‌صدا جایگزین نمی‌کند.** اگر گراف جاری دست‌کاری شده
     باشد، اول صریح می‌پرسد. دلیل: کار مربی نباید با یک کلیک اشتباه پاک شود.

     چرا applyTemplate فقط از طریق toolbar صدا زده می‌شود: تا یک نقطهٔ ورود
     باشد و رفتار «تأیید صریح» قابل حسابرسی بماند. */
  function graphIsPristine() {
    try { return JSON.stringify(pkg) === JSON.stringify(pristineSnapshot); } catch (e) { return false; }
  }
  function applyTemplate(key) {
    var next = packageForTemplate(key);
    if (!next) { document.getElementById('stp-be-status').textContent='قالب انتخاب‌شده در دسترس نیست.'; return; }
    if (!graphIsPristine()) {
      var meta = (TEMPLATES[key] && TEMPLATES[key].title_fa) ? TEMPLATES[key].title_fa : key;
      var okToReplace = window.confirm('با انتخاب قالب «'+meta+'» گراف فعلی جایگزین می‌شود و ویرایش‌های شما در این صفحه از بین می‌رود.\n\nادامه می‌دهید؟');
      if (!okToReplace) { renderToolbar(); return; }
    }
    pkg = next;
    selectedId = findNode(pkg.flow.start_node_id) ? pkg.flow.start_node_id : ((pkg.flow.nodes[0]||{}).id||'');
    variableJsonError = '';
    pristineSnapshot = JSON.parse(JSON.stringify(pkg));
    renderAll();
    var status = document.getElementById('stp-be-status');
    if (status) status.textContent = 'قالب «'+((TEMPLATES[key]&&TEMPLATES[key].title_fa)||key)+'» بارگذاری شد. متن‌ها را ویرایش کن؛ ذخیره یک revision پیش‌نویس می‌سازد.';
  }
  function renderToolbar() {
    var bar=document.getElementById('stp-be-toolbar');
    var templatePicker='';
    if (hasTemplates()) {
      var options=templateKeys().map(function(key){
        var meta=TEMPLATES[key]||{};
        var label=(meta.icon?meta.icon+' ':'')+(meta.title_fa||key)+(meta.status_label_fa?(' — '+meta.status_label_fa):'');
        return '<option value="'+esc(key)+'"'+(key===firstTemplateKey()?' selected':'')+'>'+esc(label)+'</option>';
      }).join('');
      templatePicker='<label style="font-size:12px;font-weight:700;background:#faf7ff;border:1px solid #e2d5f5;border-radius:8px;padding:5px 8px">📚 قالب آماده: <select id="stp-be-template" style="font-size:11px;padding:4px 6px;border:1px solid #cdb8e8;border-radius:6px;min-width:240px">'+options+'</select></label><button type="button" class="stp-c-btn" id="stp-be-apply-template" style="font-size:11px;padding:5px 8px;background:#6f42c1">بارگذاری قالب</button><span style="font-size:11px;color:#7a5b00;background:#fff8e1;border-radius:6px;padding:4px 7px">قالب یک داستان کامل و معتبر است؛ متن‌ها را ویرایش کن. پیش از جایگزینی، تأیید گرفته می‌شود.</span>';
    }
    bar.innerHTML=templatePicker+'<label style="font-size:12px;font-weight:700">شروع: <input id="stp-be-start" list="stp-be-node-list" autocomplete="off" value="'+esc(pkg.flow.start_node_id)+'"></label><label class="stp-c-btn" style="font-size:11px;padding:5px 8px;cursor:pointer">ورود JSON<input id="stp-be-import" type="file" accept="application/json,.json" hidden></label><button type="button" class="stp-c-btn" id="stp-be-export" style="font-size:11px;padding:5px 8px">خروجی JSON</button>'+
      Object.keys(TYPE_LABELS).map(function(type){return '<button type="button" class="stp-c-btn stp-be-add" data-add-node="'+type+'" style="font-size:11px;padding:5px 8px">'+TYPE_ICONS[type]+' افزودن '+TYPE_LABELS[type]+'</button>';}).join('');
    nodeListElement=document.createElement('datalist');nodeListElement.id='stp-be-node-list';bar.insertBefore(nodeListElement,bar.firstChild);
    var templateSelect=bar.querySelector('#stp-be-template');
    var applyBtn=bar.querySelector('#stp-be-apply-template');
    if(applyBtn)applyBtn.addEventListener('click',function(){applyTemplate(templateSelect?templateSelect.value:'');});
    var start=bar.querySelector('#stp-be-start'); if(start){bindNodeSuggestions(start);start.addEventListener('change',function(){var candidate=start.value.trim();if(!findNode(candidate)){document.getElementById('stp-be-status').textContent='گرهٔ شروع باید یکی از گره‌های موجود باشد.';start.value=pkg.flow.start_node_id;return;}pkg.flow.start_node_id=candidate;updateValidation();});}
    bar.querySelectorAll('[data-add-node]').forEach(function(btn){btn.addEventListener('click',function(){addNode(btn.dataset.addNode);});});
    bar.querySelector('#stp-be-import').addEventListener('change',function(){
      var file=this.files&&this.files[0];if(!file)return;
      if(file.size>MAX_BYTES){document.getElementById('stp-be-status').textContent='فایل از سقف ۴ MiB بزرگ‌تر است.';this.value='';return;}
      file.text().then(function(text){if(new TextEncoder().encode(text).length>MAX_BYTES)throw new Error('فایل از سقف ۴ MiB بزرگ‌تر است.');var next=JSON.parse(text);if(next&&next.flow&&Array.isArray(next.flow.nodes)&&next.flow.nodes.length>MAX_NODES)throw new Error('این ویرایشگر حداکثر ۵۰۰ گره را می‌پذیرد.');if(next&&next.flow&&Array.isArray(next.flow.variables)&&next.flow.variables.length>12)throw new Error('این ویرایشگر حداکثر ۱۲ متغیر را می‌پذیرد.');if(!next||next.schema_version!=='stp-game-package-1.2'||!next.flow||!Array.isArray(next.flow.nodes)||!Array.isArray(next.flow.variables)||!next.quran_anchor||typeof next.quran_anchor!=='object'||Array.isArray(next.quran_anchor)||!next.reflection||typeof next.reflection!=='object'||!next.real_world_action||typeof next.real_world_action!=='object'||!Array.isArray(next.skills)||!Array.isArray(next.mentor_evidence_labels_fa)||next.flow.nodes.some(function(n){return !n||typeof n!=='object'||typeof n.id!=='string'||!TYPE_LABELS[n.type]||(n.type==='dialogue'&&(!Array.isArray(n.lines)||n.lines.some(function(l){return !l||typeof l!=='object';})))||(n.type==='choice'&&(!Array.isArray(n.choices)||n.choices.some(function(c){return !c||typeof c!=='object';})))||(n.type==='router'&&(!Array.isArray(n.routes)||n.routes.some(function(r){return !r||typeof r!=='object';})));}))throw new Error('ساختار پایهٔ بستهٔ 1.2 معتبر نیست.');
        pkg=next;pkg.flow.layout=pkg.flow.layout||{positions:[]};if(!pkg.flow.layout||typeof pkg.flow.layout!=='object'||!Array.isArray(pkg.flow.layout.positions)||pkg.flow.layout.positions.some(function(p){return !p||typeof p.node_id!=='string'||!Number.isInteger(p.x)||!Number.isInteger(p.y)||p.x<0||p.x>5000||p.y<0||p.y>5000||!pkg.flow.nodes.some(function(n){return n.id===p.node_id;});}))throw new Error('مختصات چیدمان گراف معتبر نیست.');rebuildPositionIndex();selectedId=findNode(pkg.flow.start_node_id)?pkg.flow.start_node_id:(pkg.flow.nodes[0]||{}).id||'';variableJsonError='';renderAll();document.getElementById('stp-be-status').textContent='بستهٔ JSON بارگذاری شد؛ خطاهای ساختاری/گرافی در فهرست اعتبارسنجی نمایش داده می‌شوند.';
      }).catch(function(error){document.getElementById('stp-be-status').textContent='ورود JSON ناموفق بود: '+error.message;}).finally(function(){document.getElementById('stp-be-import').value='';});
    });
    bar.querySelector('#stp-be-export').addEventListener('click',function(){var blob=new Blob([JSON.stringify(pkg,null,2)],{type:'application/json;charset=utf-8'});var url=URL.createObjectURL(blob);var a=document.createElement('a');a.href=url;a.download='stp-branching-package-1.2.json';document.body.appendChild(a);a.click();a.remove();URL.revokeObjectURL(url);});
  }
  function uniqueId(base){var stem=String(base||'node').toLowerCase().replace(/[^a-z0-9_-]+/g,'_').replace(/^[^a-z]+/,'n_').slice(0,48)||'node';var id=stem,n=2;while(findNode(id)){id=stem+'_'+n++;}return id;}
  function addNode(type) {
    if(pkg.flow.nodes.length>=MAX_NODES){updateValidation();return;}
    var id=uniqueId(type), first=pkg.flow.nodes[0]?pkg.flow.nodes[0].id:'';
    var node;
    if(type==='dialogue')node={id:id,type:type,lines:[{speaker:'راوی',text:'متن گفت‌وگو را بنویس.'}],next_node_id:first};
    else if(type==='choice')node={id:id,type:type,prompt_fa:'پرسش انتخاب را بنویس.',choices:[{id:'option_a',label_fa:'گزینهٔ اول',feedback_fa:'بازخورد اول',target_node_id:first,effects:[]},{id:'option_b',label_fa:'گزینهٔ دوم',feedback_fa:'بازخورد دوم',target_node_id:first,effects:[]}]};
    else if(type==='router')node={id:id,type:type,routes:[{when:{var:(pkg.flow.variables[0]||{}).key||'choose_a',op:'eq',value:(pkg.flow.variables[0]||{}).initial||'a'},target_node_id:first},{default:true,target_node_id:first}]};
    else if(type==='quran_card')node={id:id,type:type,anchor_ref:'quran_anchor',next_node_id:first};
    else if(type==='reflection')node={id:id,type:type,reflection_ref:'reflection',next_node_id:first};
    else node={id:id,type:'ending',text_fa:'متن پایان داستان را بنویس.'};
    pkg.flow.nodes.push(node);if(!pkg.flow.start_node_id)pkg.flow.start_node_id=id;var i=pkg.flow.nodes.length-1;savePosition(id,24+(i%3)*270,24+Math.floor(i/3)*160);selectedId=id;renderAll();
  }
  function validateClient() {
    var issues=[],edgeCount=0;
    if(!window.STPFlowValidator||!window.STPFlowValidator.validateFlow)issues.push('ماژول اعتبارسنج گراف بارگذاری نشد.');
    else {var graph=window.STPFlowValidator.validateFlow(pkg.flow);edgeCount=graph.edgeCount;graph.issues.forEach(function(issue){issues.push(issue.path+': '+issue.message);});}
    ['title_fa','lesson_title_fa','age_group','ethical_concept_fa','behavioral_outcome_fa','parent_summary_template_fa'].forEach(function(key){if(!String(pkg[key]||'').trim())issues.push('فیلد «'+key+'» را تکمیل کن.');});
    ['arabic','translation_fa','reference','connection_fa'].forEach(function(key){if(!String(pkg.quran_anchor[key]||'').trim())issues.push('فیلد quran_anchor.'+key+' خالی است.');});
    if(variableJsonError)issues.push(variableJsonError);
    var bytes=new TextEncoder().encode(JSON.stringify(pkg)).length;
    if(bytes>MAX_BYTES)issues.push('payload از سقف ۴ MiB عبور کرده است.');
    return {issues:issues,bytes:bytes,edgeCount:edgeCount};
  }
  function updateValidation() {
    var result=validateClient(),box=document.getElementById('stp-be-validation'),button=document.getElementById('stp-be-save');
    var preview=document.getElementById('stp-be-preview');
    if(result.issues.length){box.className='stp-be-invalid';box.innerHTML='<b>اعتبارسنجی — '+result.issues.length+' مورد نیازمند اصلاح</b><ul>'+result.issues.slice(0,30).map(function(x){return '<li>'+esc(x)+'</li>';}).join('')+(result.issues.length>30?'<li>… موارد بیشتر در validator سرور بررسی می‌شوند.</li>':'')+'</ul>';button.disabled=true;button.setAttribute('aria-disabled','true');if(preview)preview.disabled=true;}
    else{box.className='stp-be-valid';box.textContent='گراف معتبر: '+pkg.flow.nodes.length+' گره، '+result.edgeCount+' انتقال، '+result.bytes+' بایت؛ server دوباره اعتبارسنجی و sanitize می‌کند.';button.disabled=false;button.removeAttribute('aria-disabled');if(preview)preview.disabled=false;}
  }
  function renderAll(){renderToolbar();renderMetadata();renderGraph();renderInspector();window.requestAnimationFrame(updateValidation);}
  document.getElementById('stp-be-save').addEventListener('click',function(){
    var result=validateClient(); if(result.issues.length){updateValidation();return;}
    var status=document.getElementById('stp-be-status'),saveButton=document.getElementById('stp-be-save');status.textContent='در حال اعتبارسنجی و ذخیرهٔ revision…';saveButton.disabled=true;
    var fd=new FormData();fd.append('action','stp_creator_save_branching_game');fd.append('_wpnonce',String(window.STP_BRANCHING_NONCE||''));fd.append('lesson_id',String(window.STP_BRANCHING_LESSON_ID||''));fd.append('package_json',JSON.stringify(pkg));
    fetch(String(window.STP_BRANCHING_POST_URL||''),{method:'POST',body:fd,credentials:'same-origin',headers:{'Accept':'application/json'}}).then(function(response){return response.json().then(function(data){if(!response.ok||!data.success)throw new Error((data.data&&data.data.message)||'ذخیره انجام نشد.');return data.data;});}).then(function(data){status.textContent='ذخیره شد: '+data.node_count+' گره و '+data.edge_count+' انتقال؛ revision در انتظار بازبینی ناظر است.';}).catch(function(error){status.textContent='خطا: '+error.message;}).finally(function(){saveButton.disabled=validateClient().issues.length>0;});
  });
  document.getElementById('stp-be-preview').addEventListener('click',function(){
    var frame=document.getElementById('stp-be-frame'),config=Object.assign({},pkg);config.title=pkg.title_fa;config.lesson_id=0;config.skill_id=0;config.dimensions={};
    var json=JSON.stringify(config).replace(/</g,'\\u003c');
    var doc='<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="'+esc(host.dataset.runtimeCss)+'"></head><body><div id="stp-game-root"></div><script>window.STP_LOCAL_PREVIEW=true;window.STP_GAME_CONFIG='+json+';</script><script src="'+esc(host.dataset.runtimeJs)+'"></script></body></html>';
    frame.hidden=false;frame.srcdoc=doc;document.getElementById('stp-be-status').textContent='پیش‌نمایش محلی اجرا می‌شود؛ هیچ نتیجه‌ای ذخیره نخواهد شد.';
  });
  rebuildPositionIndex();
  renderAll();
  var graphScroll=document.getElementById('stp-be-scroll');
  graphScroll.addEventListener('scroll',function(){graphScrollX=graphScroll.scrollLeft;graphScrollY=graphScroll.scrollTop;if(edgeRefreshFrame)return;edgeRefreshFrame=window.requestAnimationFrame(function(){edgeRefreshFrame=0;renderGraph();});},{passive:true});
}());
