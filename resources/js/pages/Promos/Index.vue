<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref, watch, onMounted  } from 'vue';
import Modal from '@/components/Modal.vue';
import { PencilRuler, ShieldCheck, ShieldX } from 'lucide-vue-next';

import Input from '@/components/ui/input/Input.vue';
import Label from '@/components/ui/label/Label.vue';
import { useAPIs } from '@/composables/useAPI';
import { Pagination } from '@/components/ui/pagination'

const propsDef = defineProps({
  filtros: Object,
  config: Object
});

const { getAPIs, putAPIs, postAPIs } = useAPIs();

const showModal = ref(false);
const activate = ref(null);
const promoToChange = ref(null);

const search = ref(propsDef.filtros?.search || '');

const page = ref(1);
const orderBy = ref('id');
const orderDirection = ref('asc');
const promos = ref([]);

const form = useForm({dias_inactivo: propsDef.config?.dias_inactivo || 5})

const showSyncModal = ref(false)
const fechasSync = ref([{date: ''}])
const fechasSyncStep = ref('init')
const syncResponse = ref([]);

const openModal = (promo, active) => {
  promoToChange.value = promo;
  showModal.value = true;
  activate.value = active;
};

const closeModal = () => {
  showModal.value = false;
  promoToChange.value = null;
  activate.value = null;
};

const activeInactive = () => {
  if (!promoToChange.value) return;
  const action = activate.value ? 'activate' : 'inactivate';

  putAPIs(`promos/${promoToChange.value.id}/${action}`, null)
  .then(response => {
    closeModal();
    getRows(
      search.value,
      page.value,
      orderBy.value,
      orderDirection.value
    );
  })
  .catch(error => console.error(error))
}

const getRows = async (search, page, orderBy, orderDirection) => {

  getAPIs('promos', search, page, 10, orderBy, orderDirection, null)
  .then(response => {
    promos.value = response
  })
  .catch(error => console.error(error))
}

watch([search], () => getRows(
    search.value,
    page.value,
    orderBy.value,
    orderDirection.value
));

onMounted(() => getRows(
  search.value,
  page.value,
  orderBy.value,
  orderDirection.value
));

const changePage = (page_selected) => {
  page.value = page_selected
  getRows(
    search.value,
    page.value,
    orderBy.value,
    orderDirection.value
  )
}

const submitConfig = () => {
  form.put(`/config_leads`)
}

const addFecha = () => {
  fechasSync.value.push({date: ''})
}

const removeFecha = (index) => {
  fechasSync.value.splice(index, 1)
}

const openSyncModal = () => {
  fechasSync.value = [{date: ''}]
  showSyncModal.value = true
  fechasSyncStep.value = 'init'
  syncResponse.value = []
}

const closeSyncModal = () => {
  showSyncModal.value = false
  fechasSync.value = [{date: ''}]
  fechasSyncStep.value = 'init'
  syncResponse.value = []
}

const syncPayments = async () => {
  const fechas = [...new Set(fechasSync.value.filter(date => date.date != ''))]

  if (!fechas.length) {
    alert('Selecciona al menos una fecha.') ///cambiar a propio alert
    return
  }

  try {
    fechasSyncStep.value = 'sync'
    executeSyncPayment(fechas, 0)

    //closeSyncModal()

  } catch (error) {
    console.error(error)
  }
}

const executeSyncPayment = (fechas, index) => {
  postAPIs(`payments/sync`, fechas[index])
  .then(response => {
    syncResponse.value.push({response: response, date: fechas[index]})
    index++
    if (index >= fechas.length) {
      console.log(syncResponse.value)
      fechasSyncStep.value = 'complete'
      
      //closeSyncModal()
    } else {
      executeSyncPayment(fechas, index)
    }
  })
  .catch(error => console.error(error))
}

</script>

<template>
  <div class="p-6 space-y-6">

    <div class="flex flex-col items-start space-y-6">
      <h1 class="text-xl font-bold">Configuraciones</h1>

      <form @submit.prevent="submitConfig" class="w-full max-w-md space-y-4">
        <div class="flex flex-col space-y-2">
          <Label required> Días inactivos </Label>
          <div class="flex items-center space-x-3">
            <div class="flex-1">
              <Input v-model="form.dias_inactivo" placeholder="Días inactivos para colocar como no contactados." class="border px-3 py-2 rounded" />
              <p v-if="form.errors.dias_inactivo" class="text-red-500 text-sm mt-1">{{ form.errors.dias_inactivo }}</p>
            </div>
            <button class="bg-blue-600 text-white px-4 py-2 rounded">
              Guardar
            </button>
          </div>
        </div>
      </form>

      <button
        @click="openSyncModal"
        class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded flex items-center gap-2"
      >
        <span>⟳</span>
        Sincronizar pagos
      </button>
    </div>

    <div class="flex justify-between">
      <h1 class="text-xl font-bold">Promociones</h1>

      <Link href="/promos/create" class="bg-blue-600 text-white px-4 py-2 rounded">
        + Nuevo
      </Link>
    </div>

    <div class="bg-white p-4 rounded shadow">
      <div class="grid grid-cols-4 gap-4">

        <div>
          <Input v-model="search" placeholder="Buscar nombre..." class="mt-[21px]"/>
        </div>
      </div>
    </div>

    <table class="w-full text-sm">
      <thead class="bg-gray-100 text-gray-600">
        <tr>
          <th class="text-left px-4 py-2">Nombre</th>
          <th class="text-left px-4 py-2">Descripción</th>
          <th class="text-left px-4 py-2">Beca</th>
          <th class="text-left px-4 py-2">Estado</th>
          <th class="text-left px-4 py-2">Acciones</th>
        </tr>
      </thead>

      <tbody>
        <tr v-for="promo in promos.rows" :key="promo.id" class="border-t hover:bg-gray-50" >
          <td class="px-4 py-2">{{ promo.nombre }}</td>
          <td class="px-4 py-2">{{ promo.descripcion }}</td>
          <td class="px-4 py-2">{{ promo.beca }} %</td>

          <td class="px-4 py-2">
            <span
              class="px-2 py-1 rounded text-xs bg-green-100 text-green-700"
              v-if="promo.activo == 1"
            >
              ACTIVO
            </span>

            <span
              class="px-2 py-1 rounded text-xs bg-red-100 text-red-700"
              v-if="promo.activo != 1"
            >
              INACTIVO
            </span>
          </td>

          <td class="text-right space-x-2 px-4 py-2">
            <div class="flex justify-end items-center gap-2">
              <Link :href="`/promos/${promo.id}/edit`" class="text-blue-600 flex items-center">
                <component :is="PencilRuler" />
              </Link>

              <button
                v-if="promo.activo"
                @click="openModal(promo, false)"
                class="text-red-600 flex items-center cursor-pointer"
              >
                <component :is="ShieldX" />
              </button>

              <button
                v-if="!promo.activo"
                @click="openModal(promo, true)"
                class="text-green-600 flex items-center cursor-pointer"
              >
                <component :is="ShieldCheck" />
              </button>
            </div>
          </td>
        </tr>
      </tbody>
    </table>

    <!-- PAGINACION -->
    <div>
      <Pagination :meta="promos.meta" @set-page="changePage"/>
    </div>

    <!-- MODAL -->
    <Modal :show="showModal" @close="closeModal">
      <h2 class="text-lg font-bold mb-2">
        Confirmar inactivación
      </h2>

      <p class="text-sm text-gray-600 mb-4" v-if="activate">
        ¿Seguro que deseas activar a
        <strong>{{ promoToChange?.nombre }}</strong>?
      </p>

      <p class="text-sm text-gray-600 mb-4" v-if="!activate">
        ¿Seguro que deseas inactivar a
        <strong>{{ promoToChange?.nombre }}</strong>?
      </p>

      <div class="flex justify-end gap-2">
        <button
          @click="closeModal"
          class="px-4 py-2 border rounded"
        >
          Cancelar
        </button>

        <button
          @click="activeInactive()"
          v-if="activate"
          class="px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700"
        >
            ACTIVAR
        </button>

        <button
          @click="activeInactive()"
          v-if="!activate"
          class="px-4 py-2 bg-red-600 text-white rounded hover:bg-red-700"
        >
            INACTIVAR
        </button>
      </div>
    </Modal>

    <!-- MODAL SINCRONIZAR PAGOS -->
    <Modal :show="showSyncModal" @close="closeSyncModal">

      <h2 class="text-lg font-bold mb-2">
        Sincronizar pagos
      </h2>

      <p class="text-sm text-gray-600 mb-4" v-if="fechasSyncStep == 'sync'">
        Sincronizando...
      </p>

      <div class="max-h-90 overflow-auto lex-1 space-y-6 overflow-y-auto p-6" v-if="fechasSyncStep == 'complete'" >
        <div v-for="syncRes in syncResponse">
          <div class="mb-2 flex items-center justify-between cursor-pointer">
            <h3 class="text-sm font-semibold text-gray-700">
              Resultado sincronización ({{ syncRes.date.date }})
            </h3>

            <span class="rounded-full px-3 py-1 text-xs font-medium"
              :class="
                syncRes.response?.success
                ? 'bg-green-100 text-green-700'
                : 'bg-red-100 text-red-700'">
              {{ syncRes.response?.success ? 'Completado' : 'Error' }}
            </span>
          </div>

          <div class="max-h-56 overflow-auto rounded-lg bg-gray-950 p-4 shadow-inner">
            <pre class="whitespace-pre-wrap font-mono text-xs leading-5 text-green-400">{{ syncRes.response?.output }}</pre>
          </div>  
        </div> 
      </div>

      <div v-if="fechasSyncStep == 'init'">
        <p class="text-sm text-gray-600 mb-4">
          Selecciona una o varias fechas para sincronizar los pagos.
        </p>

        <div class="space-y-3">

          <div
            v-for="(fecha, index) in fechasSync"
            :key="index"
            class="flex items-center gap-2"
          >

            <div class="flex-1">
              <Label>Fecha {{ index + 1 }}</Label>

              <input
                type="date"
                v-model="fechasSync[index].date"
                class="w-full border rounded px-3 py-2 mt-1"
                required
              />
            </div>

            <button
              v-if="fechasSync.length > 1"
              @click="removeFecha(index)"
              class="text-red-600 hover:text-red-800 mt-6"
              type="button"
            >
              <component :is="ShieldX" />
            </button>

          </div>

          <button
            @click="addFecha"
            type="button"
            class="text-blue-600 hover:text-blue-800 text-sm font-semibold"
          >
            + Agregar otra fecha
          </button>

        </div>
      </div>

      <div class="flex justify-end gap-2 mt-6" v-if="fechasSyncStep == 'init'">

        <button
          @click="closeSyncModal"
          class="px-4 py-2 border rounded"
        >
          Cancelar
        </button>

        <button
          @click="syncPayments"
          class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700"
        >
          SINCRONIZAR
        </button>

      </div>

      <div class="flex justify-end gap-2 mt-6" v-if="fechasSyncStep == 'complete'">

        <button
          @click="closeSyncModal"
          class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700"
        >
          CERRAR
        </button>

      </div>

    </Modal>

  </div>
</template>