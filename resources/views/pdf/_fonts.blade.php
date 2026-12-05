@php($fonts = 'file://'.resource_path('fonts'))
<style>
    @font-face { font-family: 'plex'; font-weight: 300; font-style: normal; src: url('{{ $fonts }}/IBMPlexSans-Light.ttf') format('truetype'); }
    @font-face { font-family: 'plex'; font-weight: 400; font-style: normal; src: url('{{ $fonts }}/IBMPlexSans-Regular.ttf') format('truetype'); }
    @font-face { font-family: 'plex'; font-weight: 600; font-style: normal; src: url('{{ $fonts }}/IBMPlexSans-SemiBold.ttf') format('truetype'); }
    @font-face { font-family: 'plex'; font-weight: 700; font-style: normal; src: url('{{ $fonts }}/IBMPlexSans-SemiBold.ttf') format('truetype'); }
    * { font-family: 'plex', sans-serif; }
</style>
