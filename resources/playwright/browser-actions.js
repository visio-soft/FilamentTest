({ action, ...data }) => {
    const visible = element => element && (element.offsetWidth > 0 || element.offsetHeight > 0)
    const dispatch = element => {
        element.dispatchEvent(new Event('input', { bubbles: true }))
        element.dispatchEvent(new Event('change', { bubbles: true }))
        element.dispatchEvent(new Event('blur', { bubbles: true }))
    }
    const pick = elements => elements.find(visible) || elements[0]
    const formButton = () => pick(Array.from(document.querySelectorAll('main form button[type="submit"]')))
        || pick(Array.from(document.querySelectorAll('form button[type="submit"]')))

    if (action === 'submit') {
        const button = formButton()
        if (button) button.click()
        return Boolean(button)
    }

    if (action === 'advanceWizard') {
        const button = document.querySelector('button[wire\\:target="callSchemaComponentMethod"]')
        if (visible(button)) button.click()
        return visible(button)
    }

    if (action === 'fillGeneric') {
        const form = Array.from(document.forms).find(item => item.querySelector('button[type="submit"]')) || document
        form.querySelectorAll('input, textarea, select').forEach(element => {
            if (element.closest('.fi-global-search, .fi-sidebar, .fi-topbar, header') || ['hidden', 'checkbox', 'radio', 'submit', 'button'].includes(element.type)) return
            if (element.tagName === 'SELECT') element.selectedIndex = element.options.length > 1 ? 1 : 0
            else element.value = element.type === 'email' ? 'test@example.com' : element.type === 'number' ? '123' : element.type === 'password' ? 'Alp236330@' : 'Automated Playwright Text'
            dispatch(element)
        })
        const trix = document.querySelector('trix-editor')
        if (trix) {
            trix.editor.setSelectedRange([0, trix.editor.getDocument().toString().length])
            trix.editor.insertString('Automated Generic Playwright Text')
        }
        return true
    }

    if (action === 'validationErrors') {
        return Array.from(document.querySelectorAll('.fi-fo-field-wrp-error-message, .text-danger-600, .fi-fo-error-message'))
            .map(element => element.innerText.trim())
            .filter(Boolean)
    }

    if (action === 'search') {
        const input = Array.from(document.querySelectorAll('main input')).find(element =>
            Array.from(element.attributes).some(attribute => attribute.name.includes('wire:model') && attribute.value.includes('tableSearch'))
        ) || Array.from(document.querySelectorAll('main input[type="search"], main input[type="text"]')).find(element =>
            !element.closest('.fi-global-search, .fi-topbar, header, .fi-sidebar')
        )
        if (!input) return false
        input.value = data.query
        dispatch(input)
        return true
    }

    if (action === 'openEdit') {
        const root = document.querySelector('.fi-ta-content, table, main') || document
        const row = Array.from(root.querySelectorAll('tr, .fi-ta-record')).find(element => element.innerText.toLowerCase().includes(data.query.toLowerCase()))
        const scope = row || root
        const link = Array.from(scope.querySelectorAll('a[href*="/edit"]')).find(element => element.href)
        if (link) return { type: 'link', url: link.href }
        const trigger = scope.querySelector('.fi-dropdown-trigger, button[aria-haspopup="menu"], button[aria-expanded]')
        if (trigger) {
            trigger.click()
            return { type: 'dropdown' }
        }
        return null
    }

    if (action === 'openDropdownEdit') {
        const link = Array.from(document.querySelectorAll('.fi-dropdown-panel a[href*="/edit"], a[href*="/edit"]')).find(element => element.href)
        if (link) return { type: 'link', url: link.href }
        const button = Array.from(document.querySelectorAll('.fi-dropdown-panel button, .fi-dropdown-panel a')).find(element => /edit|düzenle/i.test(element.innerText + ' ' + (element.title || '') + ' ' + (element.getAttribute('aria-label') || '')))
        if (!button) return null
        button.click()
        return { type: 'click' }
    }

    if (action === 'clickText') {
        const element = Array.from(document.querySelectorAll(data.selector)).find(item => item.textContent.includes(data.text))
        if (element) element.click()
        return Boolean(element)
    }

    if (action === 'clickSelectorOrText') {
        const element = document.querySelector(data.selector)
            || Array.from(document.querySelectorAll(data.fallbackSelector)).find(item => data.labels.some(label => item.textContent.includes(label)))
        if (element) element.click()
        return Boolean(element)
    }

    if (action === 'firstSelectValue') {
        const select = document.querySelector(data.selector)
        if (!select) return null
        return Array.from(select.options).find(option => option.value)?.value || ''
    }

    if (action === 'modalError') {
        return document.querySelector(data.selector)?.textContent || null
    }

    if (action === 'alpineReady') {
        return typeof window.Alpine !== 'undefined'
    }

    if (action === 'deleteRecord') {
        return (async () => {
            const matches = element => {
                const text = `${element.innerText.trim()} ${element.getAttribute('aria-label') || ''}`.toLocaleLowerCase('tr')
                return data.labels.some(label => text.includes(label))
            }
            const row = Array.from(document.querySelectorAll('table tbody tr')).find(element => element.innerText.toLowerCase().includes(data.query.toLowerCase()))
            if (!row) throw new Error(`Row not found: ${data.query}`)
            let button = Array.from(row.querySelectorAll('button, a, [role="button"]')).find(matches)
            if (!button) {
                row.querySelector('.fi-ta-actions button, .fi-dropdown-trigger')?.click()
                await new Promise(resolve => setTimeout(resolve, 1000))
                button = Array.from(document.querySelectorAll('.fi-dropdown-list button, .fi-dropdown-list a')).find(matches)
            }
            if (!button) throw new Error('Delete action not found')
            button.click()
            return true
        })()
    }

    if (action === 'confirmDelete') {
        const buttons = Array.from(document.querySelectorAll('.fi-modal button, [role="dialog"] button')).filter(visible)
        const button = buttons.find(element => /danger/.test(element.className) && element.type === 'submit')
            || buttons.find(element => /danger/.test(element.className))
            || buttons.find(element => /sil|delete|evet|confirm|onayla/i.test(element.innerText.trim()))
        button?.click()
        return Boolean(button)
    }

    return null
}
