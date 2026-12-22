const parseMinutes = (hhmm) => {
    const [h, m] = String(hhmm).split(':').map(Number);

    return (h * 60) + (m || 0);
};

const formatMinutes = (totalMinutes) => {
    const clamped = Math.max(0, Math.min(23 * 60 + 59, Math.round(totalMinutes)));
    const h = String(Math.floor(clamped / 60)).padStart(2, '0');
    const m = String(clamped % 60).padStart(2, '0');

    return `${h}:${m}`;
};

const registerAgendaScheduler = () => {
    if (! window.Alpine || window.__clinicaAgendaSchedulerRegistered) {
        return;
    }

    window.__clinicaAgendaSchedulerRegistered = true;

    window.Alpine.data('agendaScheduler', (config) => ({
        gridStartHour: Number(config.gridStartHour ?? 7),
        gridEndHour: Number(config.gridEndHour ?? 20),
        slotInterval: Number(config.slotInterval ?? 15),
        canReschedule: Boolean(config.canReschedule ?? false),
        appointmentsIndex: config.appointmentsIndex ?? {},
        busyIndex: config.busyIndex ?? {},
        businessHours: config.businessHours ?? {},
        dragging: null,
        preview: null,

        init() {
            if (config.autoMobileSwitch && window.matchMedia('(max-width: 768px)').matches) {
                this.$wire.set('view', 'timeline');
            }
        },

        onDragStart(event, appointmentId) {
            if (! this.canReschedule) {
                event.preventDefault();
                return;
            }

            const item = this.appointmentsIndex[String(appointmentId)];

            if (! item || ! item.movable) {
                event.preventDefault();
                return;
            }

            this.dragging = item;
            this.preview = null;

            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(appointmentId));
            }
        },

        onColumnDragOver(event, columnMeta) {
            if (! this.canReschedule || ! this.dragging) {
                return;
            }

            event.preventDefault();

            const rect = event.currentTarget.getBoundingClientRect();
            const relY = Math.max(0, Math.min(rect.height - 1, event.clientY - rect.top));
            const pxPerMin = 0.8; // 48px per hour = 0.8px per min
            const rawMinutes = (this.gridStartHour * 60) + (relY / pxPerMin);
            const snappedStart = Math.round(rawMinutes / this.slotInterval) * this.slotInterval;
            const duration = Math.max(15, Number(this.dragging.durationMinutes || this.slotInterval));
            const minBound = this.gridStartHour * 60;
            const maxBound = (this.gridEndHour * 60) - duration;
            const startMin = Math.max(minBound, Math.min(maxBound, snappedStart));
            const endMin = startMin + duration;

            const startTime = formatMinutes(startMin);
            const endTime = formatMinutes(endMin);
            const targetProfId = columnMeta.professionalId
                ? Number(columnMeta.professionalId)
                : Number(this.dragging.professionalId);

            const check = this.evaluateMove(
                this.dragging,
                columnMeta.date,
                Number(columnMeta.isoWeekday),
                startMin,
                endMin,
                targetProfId,
            );

            this.preview = {
                colKey: columnMeta.colKey,
                date: columnMeta.date,
                professionalId: targetProfId,
                startTime,
                endTime,
                rowStart: Math.floor((startMin - (this.gridStartHour * 60)) / 5) + 1,
                rowSpan: Math.max(3, Math.floor(duration / 5)),
                status: check.status,
                message: check.message,
            };
        },

        onColumnDrop(event, columnMeta) {
            if (! this.canReschedule || ! this.dragging) {
                return;
            }

            event.preventDefault();

            if (! this.preview || this.preview.colKey !== columnMeta.colKey) {
                this.onColumnDragOver(event, columnMeta);
            }

            const currentDrag = this.dragging;
            const currentPreview = this.preview;
            this.dragging = null;
            this.preview = null;

            if (! currentDrag || ! currentPreview) {
                return;
            }

            if (currentPreview.status === 'bad') {
                return;
            }

            this.$wire.prepareReschedule(
                Number(currentDrag.id),
                currentPreview.date,
                currentPreview.startTime,
                currentPreview.endTime,
                currentPreview.professionalId,
            );
        },

        onDragEnd() {
            this.dragging = null;
            this.preview = null;
        },

        evaluateMove(item, targetDate, isoWeekday, startMin, endMin, targetProfId) {
            if (item.visitScheduleId && Number(item.professionalId) !== Number(targetProfId)) {
                return {
                    status: 'bad',
                    message: 'Cita de especialista visitante no puede cambiar de profesional.',
                };
            }

            const profEvents = Object.values(this.appointmentsIndex).filter((other) => {
                return Number(other.id) !== Number(item.id)
                    && other.date === targetDate
                    && Number(other.professionalId) === Number(targetProfId)
                    && other.occupiesSlot;
            });

            for (const other of profEvents) {
                if (startMin < other.endMin && endMin > other.startMin) {
                    return {
                        status: 'bad',
                        message: `Conflicto con cita ${other.code} (${other.startTime} - ${other.endTime}).`,
                    };
                }
            }

            const busyKey = `${targetProfId}:${targetDate}`;
            const busySlots = this.busyIndex[busyKey] ?? [];

            for (const busy of busySlots) {
                if (startMin < busy.endMin && endMin > busy.startMin) {
                    return {
                        status: 'bad',
                        message: `Bloqueo en Google Calendar (${busy.startTime} - ${busy.endTime}).`,
                    };
                }
            }

            const dayCfg = this.businessHours[String(isoWeekday)];

            if (! dayCfg || ! dayCfg.enabled) {
                return {
                    status: 'warn',
                    message: 'Fuera de horario habitual (día cerrado en ajustes).',
                };
            }

            const fitsShift = (dayCfg.shifts ?? []).some((shift) => {
                return startMin >= parseMinutes(shift.start) && endMin <= parseMinutes(shift.end);
            });

            if (! fitsShift) {
                return {
                    status: 'warn',
                    message: 'Fuera de franja de atención configurada.',
                };
            }

            return {
                status: 'ok',
                message: 'Horario disponible.',
            };
        },
    }));
};

document.addEventListener('alpine:init', registerAgendaScheduler);

if (window.Alpine) {
    registerAgendaScheduler();
}
