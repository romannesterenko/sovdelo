export function matchesTaskSearch(id:number, text:string, query:string):boolean {
 const value=query.trim();
 if(!value)return true;
 if(/^#?\d+$/.test(value))return String(id)===value.replace(/^#/,'');
 return text.toLowerCase().includes(value.toLowerCase());
}
