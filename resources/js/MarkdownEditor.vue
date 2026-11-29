<script setup lang="ts">
import {ref} from 'vue';
import MarkdownView from './MarkdownView.vue';
const props=defineProps<{modelValue:string|null;rows:number;maxlength:number;placeholder?:string;label:string}>();
const emit=defineEmits<{ 'update:modelValue':[string] }>();
const editing=ref(false);
function input(e:Event){emit('update:modelValue',(e.target as HTMLTextAreaElement).value)}
</script>
<template><div class="markdown-editor"><small>{{label}}</small><div class="md-tabs"><button type="button" :aria-pressed="!editing" @click="editing=false">Просмотр</button><button type="button" :aria-pressed="editing" @click="editing=true">Редактировать</button></div><textarea v-if="editing" :aria-label="label" :value="props.modelValue??''" :rows="rows" :maxlength="maxlength" :placeholder="placeholder" @input="input"></textarea><MarkdownView v-else :source="modelValue"/></div></template>
