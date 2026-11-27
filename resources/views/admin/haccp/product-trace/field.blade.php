{{-- One editable cell of a trace form row (Alpine scope: f, row). $size: table | card. --}}
@php
    $classes = $size === 'card'
        ? 'w-full text-xs text-ink/70 bg-white border border-black/10 rounded-md px-2 py-1.5 outline-none'
        : 'w-full bg-white border border-black/10 rounded-md px-1.5 py-1 outline-none';
@endphp
<template x-if="f.type === 'select'">
    <select x-model="row[f.key]" class="{{ $classes }}">
        <option value=""></option>
        <template x-for="(label, value) in f.options" :key="value"><option :value="value" :selected="value === row[f.key]" x-text="label"></option></template>
    </select>
</template>
<template x-if="f.type === 'textarea'">
    <textarea x-model="row[f.key]" rows="{{ $size === 'card' ? 2 : 1 }}" maxlength="2000" class="{{ $classes }} resize-none leading-relaxed"></textarea>
</template>
<template x-if="!['select', 'textarea'].includes(f.type)">
    <input x-model="row[f.key]" :type="f.type === 'number' ? 'number' : 'text'" :placeholder="f.hint" maxlength="2000" class="{{ $classes }}">
</template>
