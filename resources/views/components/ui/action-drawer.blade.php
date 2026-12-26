@props([
    'id' => 'action-drawer',
    'title' => 'Details',
    'width' => 'default',
])

<div
    x-data="actionDrawer()"
    x-init="$nextTick(() => { if ($refs.body.querySelector('[data-drawer-error-summary]')) open({ title: @js($title), width: @js($width) }) })"
    x-on:keydown.escape.window="onEscape($event)"
    x-on:kk-drawer:close="close()"
    x-on:keydown.tab="trapFocus($event)"
    x-on:submit="onSubmit($event)"
    class="kk-drawer-root"
    :aria-hidden="(!isOpen).toString()"
>
    <div
        class="kk-drawer-backdrop"
        x-cloak
        x-show="isOpen"
        x-transition.opacity
        x-on:click="close()"
        aria-hidden="true"
    ></div>

    <section
        id="{{ $id }}"
        class="kk-action-drawer"
        x-cloak
        :class="{ 'is-wide': width === 'wide' }"
        x-show="isOpen"
        x-transition:enter="kk-drawer-enter"
        x-transition:enter-start="kk-drawer-enter-start"
        x-transition:enter-end="kk-drawer-enter-end"
        x-transition:leave="kk-drawer-leave"
        x-transition:leave-start="kk-drawer-leave-start"
        x-transition:leave-end="kk-drawer-leave-end"
        role="dialog"
        aria-modal="true"
        aria-labelledby="{{ $id }}-title"
        tabindex="-1"
        x-ref="panel"
    >
        <header class="kk-drawer-header">
            <div>
                <h2 id="{{ $id }}-title" class="kk-drawer-title" x-text="title || @js($title)">{{ $title }}</h2>
                <p class="kk-drawer-subtitle" x-show="subtitle" x-text="subtitle"></p>
            </div>
            <button type="button" class="btn btn-icon btn-ghost-secondary" aria-label="Drawer बंद करें" x-on:click="close()">
                <i class="ti ti-x" aria-hidden="true"></i>
            </button>
        </header>

        <div class="kk-drawer-body" x-ref="body">
            {{ $slot }}
        </div>

        @isset($footer)
            <footer class="kk-drawer-footer">
                {{ $footer }}
            </footer>
        @endisset

        <div
            class="kk-confirmation-backdrop"
            x-cloak
            x-show="confirmOpen"
            x-transition.opacity
            aria-hidden="true"
        >
            <section
                class="kk-confirmation-dialog"
                x-show="confirmOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="{{ $id }}-confirmation-title"
                aria-describedby="{{ $id }}-confirmation-message"
                tabindex="-1"
                data-confirmation-dialog
                x-on:click.stop
            >
                <header class="kk-confirmation-header">
                    <span class="kk-confirmation-icon" aria-hidden="true"><i class="ti ti-clipboard-check"></i></span>
                    <div>
                        <h2 id="{{ $id }}-confirmation-title" x-text="confirmationTitle">कार्रवाई की पुष्टि करें</h2>
                        <p>कृपया विवरण जाँच लें</p>
                    </div>
                </header>
                <div class="kk-confirmation-body">
                    <p id="{{ $id }}-confirmation-message" x-text="confirmationMessage"></p>
                    <ul class="kk-confirmation-details" x-show="confirmationDetails.length">
                        <template x-for="(detail, index) in confirmationDetails" :key="index">
                            <li x-text="detail"></li>
                        </template>
                    </ul>
                </div>
                <footer class="kk-confirmation-footer">
                    <button type="button" class="btn btn-outline-secondary" x-ref="confirmationCancel" x-on:click="cancelConfirmation()">वापस जाएँ</button>
                    <button type="button" class="btn btn-primary" x-on:click="confirmSubmission()" x-text="confirmationActionLabel">हाँ, आगे बढ़ें</button>
                </footer>
            </section>
        </div>
    </section>
</div>

