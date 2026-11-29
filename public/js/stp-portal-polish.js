(function(){
  'use strict';
  const labels = new Set(['blog', 'sample page', 'وبلاگ', 'صفحه نمونه']);
  const selectors = ['header a','nav a','#site-navigation a','.main-navigation a','.primary-navigation a','.site-footer a','footer a'];
  function clean(){
    const links = new Set();
    selectors.forEach((selector)=>document.querySelectorAll(selector).forEach((a)=>links.add(a)));
    links.forEach((a)=>{
      const label = (a.innerText || a.textContent || '').replace(/\s+/g,' ').trim().toLowerCase();
      if (!labels.has(label)) return;
      const item = a.closest('li');
      if (item) item.remove(); else a.remove();
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', clean, {once:true});
  else clean();
  const observer = new MutationObserver(clean);
  observer.observe(document.documentElement, {childList:true,subtree:true});
  window.setTimeout(()=>observer.disconnect(),5000);
})();
