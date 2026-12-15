<script setup>
import { ref } from 'vue'
import { brand, lang, tr } from './locale'
import './public.css'

const menu = ref(false)
function changeLanguage(event) {
  localStorage.setItem('locale', event.target.value)
  window.location.reload()
}
</script>

<template>
  <header class="dl-header" @keydown.esc="menu = false">
    <div class="dl-width dl-nav">
      <RouterLink class="dl-brand" to="/" @click="menu = false">
        <img src="/logo-192x192.png" width="46" height="46" alt="">
        <span>{{ brand }}<small>{{ lang === 'en' ? 'LAB MANAGEMENT' : 'DIGITAL LAB' }}</small></span>
      </RouterLink>
      <template v-if="$slots.default">
        <nav id="dl-links" :class="{ expanded: menu }" @click="menu = false"><slot /></nav>
      </template>
      <div class="dl-actions">
        <label class="dl-lang">
          <i class="pi pi-globe" aria-hidden="true"></i>{{ {ar:'العربية', en:'English', ku:'کوردی'}[lang] }}
          <i class="pi pi-angle-down" aria-hidden="true"></i>
          <select :value="lang" :aria-label="tr('اللغة','Language','زمان')" @change="changeLanguage">
            <option value="ar">العربية</option><option value="en">English</option><option value="ku">کوردی</option>
          </select>
        </label>
        <slot name="action" />
        <button v-if="$slots.default" class="dl-square dl-menu" :aria-expanded="menu" aria-controls="dl-links"
          :aria-label="tr('القائمة','Menu','لیست')" @click="menu = !menu">
          <i class="pi" :class="menu ? 'pi-times' : 'pi-bars'"></i>
        </button>
      </div>
    </div>
  </header>
</template>
