<script setup lang="ts">
import {ref} from 'vue';
import MarkdownView from './MarkdownView.vue';
const props=defineProps<{modelValue:string|null;rows:number;maxlength:number;placeholder?:string;label:string;compact?:boolean}>();
const emit=defineEmits<{ 'update:modelValue':[string] }>();
const editing=ref(false),expanded=ref(false);
function input(e:Event){emit('update:modelValue',(e.target as HTMLTextAreaElement).value)}
</script>
<template><div class="markdown-editor" :class="{'work-md-collapsed':compact&&!editing&&!expanded&&(modelValue?.length||0)>180}"><small>{{label}}</small><div class="md-tabs"><button type="button" :aria-pressed="!editing" @click="editing=false">Просмотр</button><button type="button" :aria-pressed="editing" @click="editing=true">Редактировать</button></div><textarea v-if="editing" :aria-label="label" :value="props.modelValue??''" :rows="rows" :maxlength="maxlength" :placeholder="placeholder" @input="input"></textarea><MarkdownView v-else :source="modelValue"/><button v-if="compact&&!editing&&(modelValue?.length||0)>180" type="button" class="work-expand" :aria-expanded="expanded" @click="expanded=!expanded">{{expanded?'Свернуть описание ↑':'Развернуть описание ↓'}}</button></div></template>
