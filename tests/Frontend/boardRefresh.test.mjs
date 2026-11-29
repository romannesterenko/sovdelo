import test from 'node:test';
import assert from 'node:assert/strict';
const {sameBoardData,canApplyBoardRefresh}=await import(process.env.SOVDELO_REFRESH_MODULE);
test('unchanged snapshots do not need replacement',()=>{assert.equal(sameBoardData([{id:1,version:2}],[{id:1,version:2}]),true);assert.equal(sameBoardData([{id:1,version:2}],[{id:1,version:3}]),false)});
test('stale or blocked requests cannot apply',()=>{assert.equal(canApplyBoardRefresh(1,2,false),false);assert.equal(canApplyBoardRefresh(1,1,true),false);assert.equal(canApplyBoardRefresh(1,1,false),true)});
