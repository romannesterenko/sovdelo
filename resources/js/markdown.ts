// Deliberately limited Markdown subset. All user text is escaped before HTML output.
export const escapeHtml=(s:string)=>s.replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]!));
export function safeLink(s:string):boolean {return /^https?:\/\/[^\s]+$/i.test(s)&&!/[\u0000-\u001f\u007f]/.test(s)}
function inline(s:string):string {
 const re=/(`[^`\n]+`|\[[^\]\n]+\]\([^\s)]+\)|\*\*[^*\n]+\*\*|\*[^*\n]+\*)/g;
 let out='',last=0;for(const m of s.matchAll(re)){const v=m[0],i=m.index!;out+=escapeHtml(s.slice(last,i));last=i+v.length;
 if(v.startsWith('`'))out+='<code>'+escapeHtml(v.slice(1,-1))+'</code>';
 else if(v.startsWith('[')){const p=v.lastIndexOf(']('),url=v.slice(p+2,-1);out+=safeLink(url)?`<a href="${escapeHtml(url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(v.slice(1,p))}</a>`:escapeHtml(v)}
 else {const bold=v.startsWith('**'),tag=bold?'strong':'em';out+=`<${tag}>${escapeHtml(v.slice(bold?2:1,bold?-2:-1))}</${tag}>`}}
 return out+escapeHtml(s.slice(last));
}
function highlight(s:string,lang:string):string {
 if(!/^(bash|sh|shell|zsh|js|javascript|ts|typescript|php|python|py|json|sql)$/i.test(lang))return escapeHtml(s);
 const re=/("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|(?:^|\s)#[^\n]*|\b(?:if|else|then|fi|for|while|do|done|function|return|const|let|var|class|import|from|true|false|null|SELECT|FROM|WHERE|git|npm|php|unzip|ls|echo)\b|\b\d+\b)/gm;
 let out='',last=0;for(const m of s.matchAll(re)){const i=m.index!;out+=escapeHtml(s.slice(last,i))+`<span class="md-token">${escapeHtml(m[0])}</span>`;last=i+m[0].length}return out+escapeHtml(s.slice(last));
}
export function renderMarkdown(source:string):{html:string;codes:string[]} {
 const lines=source.replace(/\r\n?/g,'\n').split('\n'),codes:string[]=[],out:string[]=[];let i=0;
 const cells=(s:string)=>s.trim().replace(/^\||\|$/g,'').split('|').map(x=>x.trim());
 while(i<lines.length){const line=lines[i];if(!line.trim()){i++;continue}
 const fence=line.match(/^\s*(`{3,}|~{3,})\s*([\w+-]*)\s*$/);if(fence){i++;const body:string[]=[];while(i<lines.length&&!new RegExp('^\\s*'+fence[1][0]+'{'+fence[1].length+',}\\s*$').test(lines[i]))body.push(lines[i++]);if(i<lines.length)i++;const code=body.join('\n'),index=codes.push(code)-1;out.push(`<div class="md-code"><div class="md-code-bar"><span>${escapeHtml(fence[2]||'Код')}</span><button type="button" data-md-copy="${index}">Копировать код</button></div><pre><code>${highlight(code,fence[2])}</code></pre></div>`);continue}
 const h=line.match(/^(#{1,6})\s+(.+)$/);if(h){out.push(`<h${h[1].length}>${inline(h[2])}</h${h[1].length}>`);i++;continue}
 if(line.includes('|')&&i+1<lines.length&&cells(lines[i+1]).every(c=>/^:?-{3,}:?$/.test(c))&&cells(line).length===cells(lines[i+1]).length){const head=cells(line);i+=2;let table='<div class="md-table"><table><thead><tr>'+head.map(c=>'<th>'+inline(c)+'</th>').join('')+'</tr></thead><tbody>';while(i<lines.length&&lines[i].includes('|')&&lines[i].trim()){table+='<tr>'+cells(lines[i++]).map(c=>'<td>'+inline(c)+'</td>').join('')+'</tr>'}out.push(table+'</tbody></table></div>');continue}
 const list=line.match(/^\s*([-+*]|\d+\.)\s+(.+)$/);if(list){const ordered=/\d/.test(list[1]),tag=ordered?'ol':'ul',pattern=ordered?/^\s*\d+\.\s+(.+)$/:/^\s*[-+*]\s+(.+)$/;let html=`<${tag}>`;while(i<lines.length){const m=lines[i].match(pattern);if(!m)break;html+='<li>'+inline(m[1])+'</li>';i++}out.push(html+`</${tag}>`);continue}
 out.push('<div class="md-line">'+inline(line)+'</div>');i++;
 }return {html:out.join('\n'),codes};
}
