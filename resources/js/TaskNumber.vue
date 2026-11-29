<script setup lang="ts">
import {ref,watch} from 'vue';
const props=defineProps<{id:number}>();
const notice=ref('');
watch(()=>props.id,()=>notice.value='');
async function copy(){
 const id=props.id;
 try{await navigator.clipboard.writeText(`#${id}`);if(props.id===id)notice.value='Скопировано';}
 catch{if(props.id===id)notice.value='Не удалось скопировать';}
}
</script>
<template><span class="task-number"><button type="button" class="task-number-button" :aria-label="'Копировать номер задачи #'+id" title="Копировать номер задачи" @click.stop="copy" @keydown.enter.stop @keydown.space.stop @dragstart.stop.prevent>#{{id}} <span aria-hidden="true">⧉</span></button><small v-if="notice" role="status">{{notice}}</small></span></template>
