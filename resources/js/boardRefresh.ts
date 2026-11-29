export function sameBoardData(a:unknown,b:unknown):boolean {return JSON.stringify(a)===JSON.stringify(b)}
export function canApplyBoardRefresh(start:number,current:number,blocked:boolean):boolean {return start===current&&!blocked}
