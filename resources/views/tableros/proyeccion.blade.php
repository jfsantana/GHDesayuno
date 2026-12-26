{{-- Proyección de comidas del hotel para el gerente. Solo cantidades: nunca una reserva ni un nombre. --}}
<x-layouts.app titulo="Proyección de comidas">
    <x-encabezado titulo="Proyección de comidas" subtitulo="Lo que se espera por día, separado entre huéspedes en casa y reservas por llegar" />

    @include('tableros._proyeccion')
</x-layouts.app>
