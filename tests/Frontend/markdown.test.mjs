import test from 'node:test';
import assert from 'node:assert/strict';
const {renderMarkdown}=await import(process.env.SOVDELO_MARKDOWN_MODULE);
test('code is copied without markup and preserves spaces',()=>{const code='  git status --short\nOUT="$HOME/a.zip"\n';const r=renderMarkdown('```bash\n'+code+'\n```');assert.deepEqual(r.codes,[code]);assert.match(r.html,/data-md-copy="0"/);assert.match(r.html,/md-token/)});
test('raw HTML and unsafe links are inert',()=>{const r=renderMarkdown('<img src=x onerror=alert(1)>\n[x](javascript:alert)\n[x](https://example.org/"onclick="x)\n```html\n<script>alert(1)</script>\n```');assert.doesNotMatch(r.html,/<img|<script|href="javascript:| onclick="/);assert.match(r.html,/&lt;img/);assert.match(r.html,/&quot;/)});
test('headings lists tables and links',()=>{const r=renderMarkdown('# Title\n**bold**\n- item\n| A | B |\n| --- | --- |\n| 1 | 2 |\n[link](https://example.org)');for(const tag of ['h1','strong','ul','table','a'])assert.match(r.html,new RegExp('<'+tag+'[ >]'))});
