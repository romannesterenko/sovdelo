import test from 'node:test';
import assert from 'node:assert/strict';
const {matchesTaskSearch}=await import(process.env.SOVDELO_TASK_SEARCH_MODULE);
test('exact task ID with and without prefix',()=>{
 for(const q of ['168','#168',' #168 '])assert.equal(matchesTaskSearch(168,'Other',q),true);
 for(const q of ['16','#16','1680','#1680','0168'])assert.equal(matchesTaskSearch(168,'Task 16 1680',q),false);
});
test('ordinary text search and empty query remain supported',()=>{
 assert.equal(matchesTaskSearch(168,'Описание задачи','ЗАДАЧИ'),true);
 assert.equal(matchesTaskSearch(168,'Описание задачи','missing'),false);
 assert.equal(matchesTaskSearch(168,'Описание задачи','  '),true);
});
