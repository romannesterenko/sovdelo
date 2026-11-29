<script setup lang="ts">
import {computed,ref} from 'vue';
import {renderMarkdown} from './markdown';
const props=defineProps<{source:string|null|undefined}>();
const rendered=computed(()=>renderMarkdown(props.source??''));
const notice=ref('');
async function copy(event:MouseEvent){const target=event.target;if(!(target instanceof HTMLButtonElement)||!target.hasAttribute('data-md-copy'))return;const code=rendered.value.codes[Number(target.dataset.mdCopy)];if(code===undefined)return;try{await navigator.clipboard.writeText(code);notice.value='Код скопирован'}catch{notice.value='Не удалось скопировать. Выделите код вручную.'}}
</script>
<template><div class="markdown-view"><div v-if="source?.trim()" v-html="rendered.html" @click="copy"></div><p v-else class="muted">Без описания</p><small role="status" v-if="notice">{{notice}}</small></div></template>
<style>
.markdown-view{min-width:0;max-width:100%;overflow-wrap:anywhere;color:var(--text);font-size:14px;line-height:1.6}.markdown-view h1,.markdown-view h2,.markdown-view h3,.markdown-view h4,.markdown-view h5,.markdown-view h6{font-size:1.1em;margin:12px 0 6px;letter-spacing:normal}.markdown-view a{color:var(--text);text-decoration:underline}.markdown-view .md-line{white-space:pre-wrap;min-height:1.5em}.markdown-view ul,.markdown-view ol{padding-left:24px}.markdown-view code{font-family:monospace}.markdown-view .md-code{border:1px solid var(--line);border-radius:8px;overflow:hidden;margin:10px 0}.md-code-bar{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 9px;background:var(--side);flex-wrap:wrap}.md-code-bar button{padding:5px 8px;font-size:12px}.markdown-view pre{margin:0;padding:12px;overflow-x:auto;white-space:pre;background:var(--side);max-width:100%;font-size:13px}.md-token{color:#299568;font-weight:600}.md-table{overflow-x:auto}.md-table table{border-collapse:collapse}.md-table th,.md-table td{border:1px solid var(--line);padding:5px 8px}.markdown-editor{min-width:0;margin-bottom:17px}.markdown-editor .md-tabs{display:flex;gap:6px;margin:6px 0}.markdown-editor .md-tabs button{padding:5px 9px;font-size:12px}.markdown-editor textarea{display:block;resize:vertical}.markdown-editor .markdown-view{border:1px solid var(--line);border-radius:9px;padding:10px}
</style>
