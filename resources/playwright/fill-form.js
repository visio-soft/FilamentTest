async (formData) => {
                const sleep = ms => new Promise(r => setTimeout(r, ms));
                const waitLivewire = async () => {
                    for (let i = 0; i < 50 && window.Livewire?.isProcessing?.(); i++) await sleep(100);
                    await sleep(150);
                };
                const getEl = key => {
                    for (const sel of [`[id="data.${key}"]`, `[id="form.${key}"]`, `[name="data.${key}"]`, `[name="form.${key}"]`, `[name="${key}"]`, `[id="${key}"]`]) {
                        const el = document.querySelector(sel);
                        if (el) return el;
                    }
                    return null;
                };
                const getLw = () => {
                    let mainEl = document.querySelector("main form [wire\\:id]") 
                                 || document.querySelector("main [wire\\:id]")
                                 || document.querySelector("form [wire\\:id]");
                    if (mainEl) {
                        let c = window.Livewire.find(mainEl.getAttribute("wire:id"));
                        if (c) return c;
                    }
                    if (window.Livewire.all) {
                        let all = window.Livewire.all();
                        for (let c of all) {
                            let name = c.name || "";
                            if (!name.toLowerCase().includes("topbar") && !name.toLowerCase().includes("sidebar") && !name.toLowerCase().includes("notification")) {
                                return c;
                            }
                        }
                    }
                    let first = document.querySelector("[wire\\:id]");
                    return first && window.Livewire ? window.Livewire.find(first.getAttribute("wire:id")) : null;
                };

                const parsedData = Object.fromEntries(
                    Object.entries(formData).map(([k, v]) => {
                        const val = String(v);
                        if (val.startsWith("[") && val.endsWith("]")) {
                            try { return [k, JSON.parse(val)]; } catch {}
                        }
                        const parsedVal = /^\d+$/.test(val) && val.length < 9 ? parseInt(val, 10) : v;
                        return [k, parsedVal];
                    })
                );

                for (const [key, parsedVal] of Object.entries(parsedData)) {
                    await waitLivewire();
                    const valStr = String(parsedVal);

                    try {
                        const lw = getLw();
                        if (lw) {
                            const target = lw.get("data") !== undefined ? `data.${key}` : (lw.get("form") !== undefined ? `form.${key}` : (lw.get(key) !== undefined ? key : null));
                            if (target) await lw.set(target, parsedVal);
                        }
                    } catch {}

                    try {
                        const alpineEl = Array.from(document.querySelectorAll("[x-data*=\"FormComponent\"]")).find(el =>
                            el.closest(`[wire\\:key*="data.${key}"],[wire\\:key*="form.${key}"]`)
                        );
                        if (alpineEl && window.Alpine) {
                            const alpineData = window.Alpine.$data(alpineEl);
                            if (alpineData && "state" in alpineData) {
                                const timeMatch = valStr.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);
                                if (timeMatch && "hour" in alpineData && "minute" in alpineData) {
                                    alpineData.hour = parseInt(timeMatch[1], 10);
                                    alpineData.minute = parseInt(timeMatch[2], 10);
                                    if (typeof alpineData.selectDate === "function") {
                                        alpineData.selectDate();
                                        await waitLivewire();
                                        continue;
                                    }
                                }
                                alpineData.state = parsedVal;
                            }
                        }

                        const trix = document.querySelector("trix-editor");
                        if (trix && (key === "content" || key === "description")) {
                            trix.editor.setSelectedRange([0, trix.editor.getDocument().toString().length]);
                            trix.editor.insertString(valStr);
                            await waitLivewire();
                            continue;
                        }

                        let el = getEl(key);
                        for (let i = 0; !el && i < 15; i++) {
                            await sleep(100);
                            el = getEl(key);
                        }
                        if (el) {
                            el.value = valStr;
                            el.dispatchEvent(new Event("input", { bubbles: true }));
                            el.dispatchEvent(new Event("change", { bubbles: true }));
                            if (key === "plate_txt") el.dispatchEvent(new Event("blur", { bubbles: true }));
                        }
                    } catch {}

                    await waitLivewire();
                }
            }
