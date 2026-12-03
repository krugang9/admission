<script setup>
defineProps({name:String});
const paths={
  search:['m21 21-4.4-4.4','M19 11a8 8 0 1 1-16 0 8 8 0 0 1 16 0'],
  graduate:['m2 9 10-6 10 6-10 6Z','M6 11.5V17c4 3 8 3 12 0v-5.5','M22 9v8'],
  arrow:['M5 12h14','m13 6 6 6-6 6'],
  lock:['M7 10V7a5 5 0 0 1 10 0v3','M5 10h14v11H5Z','M12 14v3'],
  people:['M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2','M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0','M22 21v-2a4 4 0 0 0-3-3.9','M16 3.1a4 4 0 0 1 0 7.8'],
  chart:['M21 13A9 9 0 1 1 11 3v10Z','M15 3v6h6a9 9 0 0 0-6-6'],
  calendar:['M4 5h16v16H4Z','M16 3v4M8 3v4M4 11h16','m8 16 2 2 5-5'],
  clock:['M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0','M12 7v5l3 2'],
  check:['m5 12 4 4L19 6'],
  cross:['m6 6 12 12M6 18 18 6'],
  cancelled:['M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0','m6 6 12 12'],
};
</script>
<template><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path v-for="(path,i) in paths[name]||paths.check" :key="i" :d="path"/></svg></template>
