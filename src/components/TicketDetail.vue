<template>
	<!--
		**`:labelId` statt `:name`** (#99). `:name` rendert ein zweites `h2` in
		einer Leiste, die `NcModal` absolut an den Rand des Overlays haengt — der
		Titel stand damit zweimal da: als weisse Schrift ueber dem Hintergrund und
		als Ueberschrift in der Karte. `labelId` benennt den Dialog ueber die
		Ueberschrift, die ohnehin da ist.
	-->
	<!--
		**Schließen sichert zuerst** (#367). `:show` fest auf `true` und
		`@update:show` statt `@close`: So blendet NcModal sich bei X oder Esc
		nicht selbst aus, sondern fragt nur an. Erst wenn alle Entwürfe
		gespeichert sind, geht das Fenster zu; scheitert das Speichern, bleibt
		es mit der Fehlermeldung offen, und nichts ist verloren.
	-->
	<NcModal
		v-if="ticket"
		size="large"
		:labelId="titleId"
		:show="true"
		@update:show="beiSchliessen">
		<!--
			Die App-Klasse MUSS hier drin stehen, nicht nur aussen an der App.
			NcModal teleportiert seinen Inhalt an den `body`; er haengt damit
			ausserhalb von `.app-projektwerk`, und jede darunter geschachtelte
			Regel geht ins Leere. Ohne diese Zeile faellt das ganze Overlay auf
			Blocksatz zurueck: Name und Firma ohne Umbruch, Flex-Abstaende weg,
			Klickflaechen unter `--default-clickable-area`.
		-->
		<div class="app-projektwerk">
			<div class="pw-detail">
				<!--
					Der Kopfbereich klebt beim Scrollen: Nummer, Titel und
					Sichtbarkeit bleiben stehen, waehrend man durch lange Kommentare
					faehrt. Er kostet dafuer dauerhaft rund 62 px Lesehoehe —
					Axels Entscheidung vom 2026-08-12.
				-->
				<header class="pw-kopf">
					<!--
						Nummer, Spaltenname und Sichtbarkeit auf **einer** Zeile und
						in **gleicher Groesse** (15 px statt 13): Fuer Axel haben die
						drei dieselbe Wertigkeit, und das soll man sehen. Der
						Schalter bleibt bei 34 px — flacher waere unter
						`--default-clickable-area`, und er ist der einzige Weg, die
						Sichtbarkeit zu aendern.

						Die CSS haelt rechts 42 px frei: Dort setzt `NcModal` seinen
						Schliessen-Knopf absolut in die Karte.
					-->
					<div class="pw-meta">
						<span class="pw-num">{{ pending ? t('projektwerk', 'Wird gespeichert …') : '#' + paddedNumber }}</span>
						<span class="pw-meta__sep" aria-hidden="true">·</span>
						<span class="pw-meta__column">{{ columnTitle }}</span>
						<span
							v-if="ticket.closedAt"
							class="pw-meta__closed"
							:class="{ 'pw-meta__closed--discarded': ticket.closedOutcome === 'discarded' }">
							{{ closedLabel }}
						</span>

						<!--
							Der Schalter zeigt sich nur der besitzenden Seite und
							blendet sich sonst selbst aus (§7); fuer alle anderen
							steht dort der Chip, sofern die Kennzeichnung fuer sie
							ueberhaupt gilt. Beides entscheidet die Komponente
							selbst — die Frage „wer darf aendern" gehoert an genau
							eine Stelle.
						-->
						<fieldset class="pw-nurlesen" :disabled="nurLesen">
							<VisibilityControl
								v-if="!pending"
								:ticket="ticket"
								:viewer="viewer"
								:showChip="showVisibility"
								@changed="$emit('changed', $event)" />
						</fieldset>

						<!--
							Im Kopf bleibt nur noch der GitHub-Bezug (#331): die
							Lebenszyklus-Aktionen (Erledigt/Verworfen/Löschen) sind in
							die feststehende Fußzeile gewandert und dort beschriftet,
							weil sie als icon-only oben rechts nicht selbsterklärend
							waren. Die GitHub-Überführung ist Kontext, keine
							Lebenszyklus-Aktion — Icon mit der Issue-Nummer im Tooltip.
						-->
						<div class="pw-detail__kopfaktionen">
							<!-- Ausstehende Vorgänge haben noch keine Kennung für den Link. -->
							<NcButton
								v-if="!pending"
								variant="tertiary"
								:ariaLabel="t('projektwerk', 'Link zum Vorgang kopieren')"
								:title="t('projektwerk', 'Link zum Vorgang kopieren')"
								@click="linkKopieren">
								<template #icon>
									<LinkVariantIcon :size="20" />
								</template>
							</NcButton>
							<a
								v-if="ticket.githubIssueNumber"
								class="pw-github-link pw-github-link--icon"
								:href="ticket.githubIssueUrl ?? undefined"
								target="_blank"
								rel="noopener noreferrer"
								:title="t('projektwerk', 'GitHub-Issue #{number}', { number: ticket.githubIssueNumber })"
								:aria-label="t('projektwerk', 'GitHub-Issue #{number}', { number: ticket.githubIssueNumber })">
								<GithubIcon :size="20" />
							</a>
							<NcButton
								v-else-if="canTransferToGithub"
								variant="tertiary"
								:disabled="busy"
								:ariaLabel="t('projektwerk', 'Nach GitHub überführen')"
								:title="t('projektwerk', 'Nach GitHub überführen')"
								@click="transferToGithub">
								<template #icon>
									<GithubIcon :size="20" />
								</template>
							</NcButton>
						</div>
					</div>

					<!--
						Der Titel ist bearbeitbar wie Beschreibung und Zuständige
						(#169) — bis dahin die einzige Angabe im Detail, die nur
						dastand. Stift oder Klick öffnen das Feld (#200); der Titel
						ist Pflicht, ein leerer wird nicht gespeichert.
					-->
					<div v-if="pending" class="pw-detail__pending" :class="{ 'pw-detail__pending--failed': pendingEntry?.state === 'failed' }">
						<p v-if="pendingEntry?.state === 'failed'">
							{{ t('projektwerk', 'Nicht gespeichert: {reason}', { reason: pendingEntry.error ?? '' }) }}
						</p>
						<p v-else>
							{{ t('projektwerk', 'Noch nicht gespeichert. Anhänge, Sichtbarkeit, Verschieben und Abschließen gehen, sobald der Vorgang gespeichert ist.') }}
						</p>
						<div v-if="pendingEntry?.state === 'failed'" class="pw-detail__pending-aktionen">
							<NcButton variant="secondary" @click="outbox.retry(pendingEntry.id)">
								{{ t('projektwerk', 'Erneut versuchen') }}
							</NcButton>
							<NcButton variant="tertiary" @click="verwerfen">
								{{ t('projektwerk', 'Verwerfen') }}
							</NcButton>
						</div>
					</div>
					<template v-if="!editingTitle">
						<div class="pw-detail__titelzeile">
							<!--
								Ein Klick genügt (#200). Anders als die Beschreibung
								ist der Titel reiner Text — kein Markdown, keine Links,
								keine Auswahl, die ein Klick zerstören könnte.
							-->
							<h2 :id="titleId" class="pw-detail__title" @click="startEditTitle">
								{{ ticket.title }}
							</h2>
							<NcButton
								v-if="!nurLesen"
								variant="tertiary"
								class="pw-detail__title-stift"
								:ariaLabel="t('projektwerk', 'Titel bearbeiten')"
								@click="startEditTitle">
								<template #icon>
									<PencilOutlineIcon :size="20" />
								</template>
							</NcButton>
						</div>
					</template>

					<div v-else class="pw-detail__title-edit">
						<NcTextField
							v-model="titleEntwurf"
							:maxlength="limits.ticketTitle"
							:labelOutside="true"
							:aria-label="t('projektwerk', 'Titel')"
							:placeholder="t('projektwerk', 'Titel')"
							:disabled="busy"
							@keydown.enter="saveTitle"
							@keydown.esc.stop="cancelEditTitle" />
						<div class="pw-detail__title-actions">
							<NcButton :disabled="busy" @click="cancelEditTitle">
								{{ t('projektwerk', 'Abbrechen') }}
							</NcButton>
							<NcButton variant="primary" :disabled="busy || !titleSpeicherbar" @click="saveTitle">
								{{ t('projektwerk', 'Speichern') }}
							</NcButton>
						</div>
					</div>

					<!--
						Die Marke steht ueber dem Titel (§9), hier als ganze Zeile.

						**`:names` ist der eigentliche Fehler aus #104.** Ohne die
						Zuordnung faellt `WaitBadge` auf die rohe Kennung zurueck und
						schrieb „wartet auf pw-carla, pw-dirk". Auf der Karte fiel es
						nicht auf, weil die kompakte Fassung Avatare zeigt und den Satz
						nur im `title` fuehrt; im Vorgang stand er sichtbar da.

						**Der Satz darunter ist entfallen** (Variante A, Axel
						2026-08-13). Er sagte dasselbe ein zweites Mal — einmal kaputt,
						einmal richtig. Die Marke ist die informativere von beiden: Sie
						traegt die Uhr als einziges farbiges Zeichen, das Datum, und mit
						#72 wird dieselbe Uhr rot. Welcher Seite die Person angehoert,
						beantwortet der Personen-Block zwei Zeilen weiter.
					-->
					<WaitBadge :state="waiting" :fromClientSide="fromClientSide" :names="memberNames" />
				</header>

				<!--
					**Die Beschreibung ist das Hauptbeschreibungsmittel** (#99) und
					damit kein blosser Absatz mehr:

					- **Markdown wie bei den Kommentaren.** Absaetze, Listen, Links.
					  Damit scheidet der einfache Klick zum Bearbeiten aus — er
					  zerstoerte jede Textauswahl und machte Links unklickbar. Der
					  Stift ist der Hauptweg, der Doppelklick die Abkuerzung.
					- **Auf 150 px gedeckelt**, sonst schoebe ein langer Text alles
					  Uebrige um mehrere hundert Pixel nach unten. Bewusst ueber
					  `max-height` und nicht ueber `-webkit-line-clamp`: Mit
					  `useExtendedMarkdown` sind Tabellen moeglich, und ein Clamp
					  greift auf `display: table` nicht — er versagte genau bei dem
					  Inhalt, fuer den der Deckel da ist.
				-->
				<div class="pw-beschreibung">
					<template v-if="!editingText">
						<!--
							Text und Stift in einer Zeile — der Stift rechts daneben
							(#200), wie beim Titel ({@see pw-detail__titelzeile}),
							statt darunter. Spart eine Zeile und ist konsistent.
						-->
						<div class="pw-beschreibung__zeile">
							<div
								ref="textbereich"
								class="pw-beschreibung__text"
								:class="{ 'pw-beschreibung__text--offen': textOffen }"
								@dblclick="startEditText">
								<NcRichText
									v-if="ticket.description"
									:text="ticket.description"
									:useMarkdown="true"
									:useExtendedMarkdown="true"
									:interactive="false" />
								<!--
									Sprechender Leerzustand (§9) — und er bietet gleich
									den Weg an, statt nur festzustellen, dass nichts da
									ist.
								-->
								<NcButton v-else-if="!nurLesen" variant="tertiary" @click="startEditText">
									<template #icon>
										<PlusIcon :size="20" />
									</template>
									{{ t('projektwerk', 'Beschreibung hinzufügen') }}
								</NcButton>
								<!--
									Der Verlauf verblasst nur, wenn wirklich etwas unter
									dem Deckel liegt (#163). Sonst blendete er die letzte
									Zeile eines vollstaendig sichtbaren Textes aus — es sah
									abgeschnitten aus, obwohl der „Mehr anzeigen"-Knopf
									(gleiche Bedingung) fehlte, weil nichts verborgen war.
								-->
								<span v-if="textZuHoch" class="pw-beschreibung__deckel" aria-hidden="true" />
							</div>

							<NcButton
								v-if="ticket.description && !nurLesen"
								variant="tertiary"
								class="pw-beschreibung__stift"
								:ariaLabel="t('projektwerk', 'Beschreibung bearbeiten')"
								@click="startEditText">
								<template #icon>
									<PencilOutlineIcon :size="20" />
								</template>
							</NcButton>
						</div>

						<NcButton
							v-if="textZuHoch"
							variant="tertiary"
							class="pw-beschreibung__mehr"
							@click="textOffen = !textOffen">
							<template #icon>
								<ChevronUpIcon v-if="textOffen" :size="20" />
								<ChevronDownIcon v-else :size="20" />
							</template>
							{{ textOffen ? t('projektwerk', 'Weniger anzeigen') : t('projektwerk', 'Mehr anzeigen') }}
						</NcButton>

						<!-- Unter dem Deckel statt in NcRichText, sonst verschwaende die Karte unter „Mehr anzeigen". -->
						<NcReferenceList
							v-if="ticket.description"
							class="pw-beschreibung__vorschau"
							:text="ticket.description"
							:interactive="false" />
					</template>

					<div v-else class="pw-beschreibung__edit">
						<!--
							**Bedien-Hilfe für das Markdown** (#161). Die Beschreibung
							wird ohnehin als Markdown gerendert; fett, Aufzählung und
							nummerierte Liste funktionieren beim Tippen längst. Die
							Knöpfe fügen nur die Syntax an der Cursorstelle ein, für
							alle, die sie nicht auswendig kennen — kein zweiter
							Editor, keine zweite Wahrheit über den Text.
						-->
						<div class="pw-beschreibung__toolbar">
							<NcButton
								variant="tertiary"
								:disabled="busy"
								:ariaLabel="t('projektwerk', 'Fett')"
								:title="t('projektwerk', 'Fett')"
								@click="applyFormat('bold')">
								<template #icon>
									<FormatBoldIcon :size="20" />
								</template>
							</NcButton>
							<NcButton
								variant="tertiary"
								:disabled="busy"
								:ariaLabel="t('projektwerk', 'Aufzählung')"
								:title="t('projektwerk', 'Aufzählung')"
								@click="applyFormat('bullet')">
								<template #icon>
									<FormatListBulletedIcon :size="20" />
								</template>
							</NcButton>
							<NcButton
								variant="tertiary"
								:disabled="busy"
								:ariaLabel="t('projektwerk', 'Nummerierte Liste')"
								:title="t('projektwerk', 'Nummerierte Liste')"
								@click="applyFormat('ordered')">
								<template #icon>
									<FormatListNumberedIcon :size="20" />
								</template>
							</NcButton>
						</div>
						<!--
							**Das Feld wächst mit dem Inhalt** (#160): eine kurze
							Beschreibung bekommt ein kompaktes Feld, eine lange
							eines, das mitwächst — bis zur Obergrenze aus der CSS,
							ab der es selbst scrollt (sonst sprengte eine sehr lange
							Beschreibung das Modal). `resize="none"`, weil das
							Mitwachsen die Höhe ohnehin führt; eine von Hand gezogene
							Höhe würde beim nächsten Tastendruck wieder überschrieben.
						-->
						<NcTextArea
							ref="texteditor"
							v-model="textEntwurf"
							:labelOutside="true"
							:aria-label="t('projektwerk', 'Beschreibung')"
							:placeholder="t('projektwerk', 'Beschreibung')"
							:disabled="busy"
							resize="none"
							@keydown.esc.stop="cancelEditText"
							@keydown.enter.ctrl.exact="saveText"
							@keydown.enter.meta.exact="saveText" />
						<div class="pw-beschreibung__actions">
							<NcButton :disabled="busy" @click="cancelEditText">
								{{ t('projektwerk', 'Abbrechen') }}
							</NcButton>
							<NcButton variant="primary" :disabled="busy || !textGeaendert" @click="saveText">
								{{ t('projektwerk', 'Speichern') }}
							</NcButton>
						</div>
					</div>
				</div>
				<fieldset class="pw-nurlesen" :disabled="nurLesen">
					<!--
					Zwei Personen, nebeneinander in einer Zeile. Mehr koennen es
					nicht werden: Nach der Entscheidung zu #97 traegt der Vorgang
					genau zwei Rollen — die anlegende Person und die zustaendige.
					Zugearbeitet wird ueber die Arbeitsschritte.

					Die sichtbare Ueberschrift entfaellt (#99); zwei Namen mit
					Avatar erklaeren sich. Fuer Screenreader bleibt sie stehen.
				-->
					<!--
					**Eckdaten, Variante B** (#345): Ersteller, Zuständigkeit und
					Fälligkeit werden gelesen; **ein** Stift öffnet Zuständig und Frist
					gemeinsam, mit Beschriftung über dem Feld und „Fertig" darunter —
					dasselbe Muster wie am Arbeitsschritt. Beide Felder speichern
					sofort; „Fertig" schließt nur.
				-->
					<div class="pw-personen">
						<h3 class="hidden-visually">
							{{ t('projektwerk', 'Personen') }}
						</h3>

						<div class="pw-person">
							<NcAvatar
								:user="ticket.creatorUserId"
								:displayName="nameOf(ticket.creatorUserId)"
								:size="32"
								:disableMenu="true"
								:hideStatus="true" />
							<span class="pw-person__body">
								<span class="pw-person__name">{{ nameOf(ticket.creatorUserId) }}</span>
								<span class="pw-person__org">{{ orgLine(ticket.creatorUserId, ticket.creatorRole, ticket.createdVia === 'tool' ? t('projektwerk', 'angelegt über KI-Werkzeug') : t('projektwerk', 'angelegt')) }}</span>
							</span>
						</div>

						<div v-if="!editingResponsible" class="pw-person">
							<template v-if="ticket.responsibleUserId">
								<NcAvatar
									:user="ticket.responsibleUserId"
									:displayName="nameOf(ticket.responsibleUserId)"
									:size="32"
									:disableMenu="true"
									:hideStatus="true" />
								<span class="pw-person__body">
									<span class="pw-person__name">{{ nameOf(ticket.responsibleUserId) }}</span>
									<span class="pw-person__org">{{ orgLine(ticket.responsibleUserId, roleOf(ticket.responsibleUserId), t('projektwerk', 'zuständig')) }}</span>
								</span>
							</template>
							<span v-else class="pw-person__body">
								<span class="pw-person__name pw-person__name--leer">{{ t('projektwerk', 'Niemand zuständig') }}</span>
							</span>
						</div>
					</div>

					<div v-if="!editingResponsible" class="pw-eckdaten__zeile">
						<div class="pw-frist" :class="{ 'pw-frist--overdue': dueOverdue, 'pw-frist--abgeschlossen': ticket.closedAt !== null }">
							<span class="pw-frist__label">
								<CalendarAlertIcon v-if="dueOverdue" :size="18" />
								<CalendarIcon v-else :size="18" />
								{{ t('projektwerk', 'Fällig bis') }}
							</span>
							<span class="pw-frist__wert">{{ dueText }}</span>
							<span v-if="dueOverdue" class="pw-frist__marke">
								{{ t('projektwerk', 'überfällig') }}
							</span>
						</div>
						<div class="pw-eckdaten__rechts">
							<DependencyList
								v-if="!pending"
								:boardId="ticket.boardId"
								:ticketId="ticket.id"
								:dependsOn="dependsOn"
								:neededBy="neededBy"
								:boardTickets="boardTickets"
								:columns="columns"
								@open="$emit('openTicket', $event)"
								@changed="$emit('linksChanged', $event)" />
							<NcButton
								class="pw-eckdaten__stift"
								variant="tertiary"
								:ariaLabel="t('projektwerk', 'Zuständigkeit, Fälligkeit und Abhängigkeiten ändern')"
								:title="t('projektwerk', 'Bearbeiten')"
								@click="startEditResponsible">
								<template #icon>
									<PencilOutlineIcon :size="20" />
								</template>
							</NcButton>
						</div>
					</div>

					<div v-else class="pw-eckdaten__edit">
						<div class="pw-eckdaten__felder">
							<div class="pw-field pw-eckdaten__person">
								<label :for="responsibleInputId">{{ t('projektwerk', 'Zuständig') }}</label>
								<NcSelectUsers
									class="pw-person__picker"
									:options="assignableOptions"
									:modelValue="responsibleOption"
									:inputId="responsibleInputId"
									:labelOutside="true"
									:disabled="busy"
									:placeholder="t('projektwerk', 'Niemand')"
									@update:modelValue="setResponsible" />
							</div>
							<div class="pw-field pw-eckdaten__frist">
								<label>{{ t('projektwerk', 'Fällig bis') }}</label>
								<NcDateTimePicker
									:modelValue="dueValue"
									type="date"
									class="pw-frist__picker"
									:clearable="true"
									:appendToBody="true"
									:disabled="busy"
									:ariaLabel="t('projektwerk', 'Fällig bis')"
									:placeholder="t('projektwerk', 'Keine Frist')"
									@update:modelValue="setDue" />
							</div>
							<DependencyList
								v-if="!pending"
								:editing="true"
								:boardId="ticket.boardId"
								:ticketId="ticket.id"
								:dependsOn="dependsOn"
								:boardTickets="boardTickets"
								@changed="$emit('linksChanged', $event)" />
						</div>
						<div class="pw-step__felder-aktionen">
							<NcButton
								variant="primary"
								:ariaLabel="t('projektwerk', 'Fertig')"
								:disabled="busy"
								@click="editingResponsible = false">
								<template #icon>
									<CheckIcon :size="20" />
								</template>
								{{ t('projektwerk', 'Fertig') }}
							</NcButton>
						</div>
					</div>

					<StepList
						ref="steps"
						:boardId="ticket.boardId"
						:ticketId="ticket.id"
						:steps="steps"
						:members="members"
						:visibility="ticket.visibility"
						:orgInternal="orgInternal"
						:customer="customer"
						@changed="$emit('stepsChanged')" />

					<!--
					**Anhaenge vor Kommentaren** — so gibt §9 die Reihenfolge vor,
					und der Code hielt sie bis #99 umgekehrt. Kommentare sind die
					einzige Liste, die unbegrenzt waechst; zuletzt behaelt alles
					darueber eine feste Position.
				-->
					<AttachmentList
						v-if="!pending"
						:boardId="ticket.boardId"
						:ticketId="ticket.id"
						:attachments="attachments"
						:hidden="hidden.attachments"
						:fileLinks="fileLinks"
						:members="members"
						@changed="$emit('attachmentsChanged')" />
				</fieldset>

				<section :class="{ 'pw-abschnitt': !pending }">
					<div
						v-if="!pending"
						class="pw-umschalter"
						role="group"
						:aria-label="t('projektwerk', 'Kommentare oder Verlauf')">
						<button
							type="button"
							class="pw-umschalter__knopf"
							:aria-pressed="unterbereich === 'comments'"
							@click="unterbereich = 'comments'">
							{{ t('projektwerk', 'Kommentare') }}
							<span v-if="comments.length > 0" class="pw-umschalter__zahl">{{ comments.length }}</span>
						</button>
						<button
							type="button"
							class="pw-umschalter__knopf"
							:aria-pressed="unterbereich === 'history'"
							@click="unterbereich = 'history'">
							{{ t('projektwerk', 'Verlauf') }}
						</button>
					</div>

					<TicketHistory
						v-if="unterbereich === 'history' && !pending"
						:boardId="ticket.boardId"
						:ticketId="ticket.id"
						:version="ticket.version"
						:changeKey="historyKey"
						:members="members" />
					<fieldset v-else class="pw-nurlesen" :disabled="nurLesen">
						<CommentList
							:boardId="ticket.boardId"
							:ticketId="ticket.id"
							:comments="comments"
							:hidden="hidden.comments"
							:members="members"
							:viewer="viewer"
							:orgInternal="orgInternal"
							:customer="customer"
							:embedded="!pending"
							@changed="$emit('commentsChanged')" />
					</fieldset>
				</section>

				<!--
					Feststehende Fußzeile (#331, neu geordnet #368): links die
					Aktionen am Vorgang, rechts abgesetzt der Ausgang. Unten rechts
					greift die Hand zum Verlassen; dort stand „Erledigt" und schloss
					den Vorgang statt des Fensters.
				-->
				<footer class="pw-detail__fuss">
					<fieldset class="pw-detail__fuss-aktionen pw-nurlesen" :disabled="nurLesen">
						<NcButton
							class="pw-detail__loeschen"
							variant="error"
							:disabled="busy || pending"
							:title="t('projektwerk', 'Endgültig löschen')"
							:ariaLabel="t('projektwerk', 'Endgültig löschen')"
							@click="$emit('delete', ticket)">
							<template #icon>
								<DeleteOutlineIcon :size="20" />
							</template>
							{{ t('projektwerk', 'Löschen') }}
						</NcButton>

						<template v-if="!ticket.closedAt">
							<NcButton
								variant="secondary"
								:disabled="busy || pending"
								:title="t('projektwerk', 'Als verworfen abschließen')"
								:ariaLabel="t('projektwerk', 'Als verworfen abschließen')"
								@click="closeWith('discarded')">
								<template #icon>
									<CancelIcon :size="20" />
								</template>
								{{ t('projektwerk', 'Verworfen') }}
							</NcButton>
							<NcButton
								variant="success"
								:disabled="busy || pending"
								:title="t('projektwerk', 'Als erledigt abschließen')"
								:ariaLabel="t('projektwerk', 'Als erledigt abschließen')"
								@click="closeWith('done')">
								<template #icon>
									<CheckIcon :size="20" />
								</template>
								{{ t('projektwerk', 'Erledigt') }}
							</NcButton>
						</template>
						<NcButton
							v-else
							variant="secondary"
							:disabled="busy || pending"
							@click="reopen">
							<template #icon>
								<RestoreIcon :size="20" />
							</template>
							{{ t('projektwerk', 'Wieder öffnen') }}
						</NcButton>
						<NcButton
							v-if="ticket.closedAt !== null"
							variant="secondary"
							:disabled="busy || pending"
							@click="setArchived(!ticket.archivedAt)">
							<template #icon>
								<ArchiveArrowUpIcon v-if="ticket.archivedAt" :size="20" />
								<ArchiveArrowDownIcon v-else :size="20" />
							</template>
							{{ ticket.archivedAt ? t('projektwerk', 'Aus dem Archiv holen') : t('projektwerk', 'Archivieren') }}
						</NcButton>
					</fieldset>

					<NcButton
						class="pw-detail__ausgang"
						variant="primary"
						:disabled="busy"
						@click="schliessen">
						{{ t('projektwerk', 'Zum Board') }}
					</NcButton>
				</footer>
			</div>
		</div>
	</NcModal>
</template>

<script lang="ts">
import type { PropType } from 'vue'
import type { TicketChanges } from '@/services/tickets'
import type { TicketEntry } from '@/stores/outboxStore'
import type { Column, Member, ViewerInfo } from '@/types/board'
import type { Attachment, Comment, FileLink, Step, Ticket, TicketLink, WaitState } from '@/types/ticket'

import { t } from '@nextcloud/l10n'
import { defineComponent } from 'vue'
import NcAvatar from '@nextcloud/vue/components/NcAvatar'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePicker from '@nextcloud/vue/components/NcDateTimePicker'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcRichText, { NcReferenceList } from '@nextcloud/vue/components/NcRichText'
import NcSelectUsers from '@nextcloud/vue/components/NcSelectUsers'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ArchiveArrowDownIcon from 'vue-material-design-icons/ArchiveArrowDownOutline.vue'
import ArchiveArrowUpIcon from 'vue-material-design-icons/ArchiveArrowUpOutline.vue'
import CalendarAlertIcon from 'vue-material-design-icons/CalendarAlert.vue'
import CalendarIcon from 'vue-material-design-icons/CalendarOutline.vue'
import CancelIcon from 'vue-material-design-icons/Cancel.vue'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import ChevronDownIcon from 'vue-material-design-icons/ChevronDown.vue'
import ChevronUpIcon from 'vue-material-design-icons/ChevronUp.vue'
import DeleteOutlineIcon from 'vue-material-design-icons/DeleteOutline.vue'
import FormatBoldIcon from 'vue-material-design-icons/FormatBold.vue'
import FormatListBulletedIcon from 'vue-material-design-icons/FormatListBulleted.vue'
import FormatListNumberedIcon from 'vue-material-design-icons/FormatListNumbered.vue'
import GithubIcon from 'vue-material-design-icons/Github.vue'
import LinkVariantIcon from 'vue-material-design-icons/LinkVariant.vue'
import PencilOutlineIcon from 'vue-material-design-icons/PencilOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import RestoreIcon from 'vue-material-design-icons/Restore.vue'
import AttachmentList from '@/components/AttachmentList.vue'
import CommentList from '@/components/CommentList.vue'
import DependencyList from '@/components/DependencyList.vue'
import StepList from '@/components/StepList.vue'
import TicketHistory from '@/components/TicketHistory.vue'
import VisibilityControl from '@/components/VisibilityControl.vue'
import WaitBadge from '@/components/WaitBadge.vue'
import { isApiError, isTransient } from '@/services/api'
import { transferTicketToGithub } from '@/services/github'
import { fetchAssignable, fetchAssignableForNew } from '@/services/steps'
import { fetchTicket, updateTicket } from '@/services/tickets'
import { showError, showSuccess } from '@/services/toast'
import { reportWriteError } from '@/services/writeError'
import { useOutboxStore } from '@/stores/outboxStore'
import { asDate, isOverdue, toIsoDay } from '@/utils/date'
import { LIMITS } from '@/utils/limits'
import { ticketLink } from '@/utils/ticketLink'

/** Ab welcher Hoehe die Beschreibung gedeckelt wird. Deckt sich mit der CSS. */
const TEXT_DECKEL_PX = 150

interface PersonOption {
	id: string
	displayName: string
	user: string
	subname?: string
}

export default defineComponent({
	name: 'TicketDetail',

	components: { ArchiveArrowDownIcon, ArchiveArrowUpIcon, AttachmentList, CalendarIcon, CalendarAlertIcon, CancelIcon, CheckIcon, ChevronDownIcon, ChevronUpIcon, CommentList, DeleteOutlineIcon, DependencyList, FormatBoldIcon, FormatListBulletedIcon, FormatListNumberedIcon, GithubIcon, LinkVariantIcon, NcAvatar, NcButton, NcDateTimePicker, NcModal, NcReferenceList, NcRichText, NcSelectUsers, NcTextArea, NcTextField, PencilOutlineIcon, PlusIcon, RestoreIcon, StepList, TicketHistory, VisibilityControl, WaitBadge },

	props: {
		ticket: { type: Object as PropType<Ticket | null>, default: null },
		columns: { type: Array as PropType<Column[]>, default: () => [] },
		members: { type: Array as PropType<Member[]>, default: () => [] },
		viewer: { type: Object as PropType<ViewerInfo | null>, default: null },
		orgInternal: { type: String, default: '' },
		/** Kunde des Projekts (#309) — Rückfall für externe Personen ohne eigene Firma. */
		customer: { type: String, default: '' },
		/** Nur die interne Seite sieht die Kennzeichnung (§9). */
		showVisibility: { type: Boolean, default: false },
		steps: { type: Array as PropType<Step[]>, default: () => [] },
		comments: { type: Array as PropType<Comment[]>, default: () => [] },
		hidden: { type: Object as PropType<{ comments: number, attachments: number }>, default: () => ({ comments: 0, attachments: 0 }) },
		attachments: { type: Array as PropType<Attachment[]>, default: () => [] },
		fileLinks: { type: Array as PropType<FileLink[]>, default: () => [] },
		dependsOn: { type: Array as PropType<TicketLink[]>, default: () => [] },
		neededBy: { type: Array as PropType<TicketLink[]>, default: () => [] },
		boardTickets: { type: Array as PropType<Ticket[]>, default: () => [] },
		waiting: { type: Object as PropType<WaitState | null>, default: null },
		/** Aus Sicht der Kundenseite formuliert. */
		fromClientSide: { type: Boolean, default: false },
		/** Ob dieses Board die GitHub-Überführung anbietet (#12). */
		githubEnabled: { type: Boolean, default: false },
		/** Das am Board hinterlegte Ziel-Repository „owner/repo" (#12). */
		githubRepo: { type: String, default: '' },
	},

	emits: ['close', 'changed', 'delete', 'stepsChanged', 'commentsChanged', 'attachmentsChanged', 'openTicket', 'linksChanged'],

	setup() {
		return { outbox: useOutboxStore(), limits: LIMITS }
	},

	data() {
		return {
			busy: false,
			unterbereich: 'comments' as 'comments' | 'history',
			/** Das Schließen läuft gerade (Entwürfe werden gesichert, #367). */
			schliesst: false,
			/** Der Titel wird gerade bearbeitet (#169). */
			editingTitle: false,
			titleEntwurf: '',
			/** Die Beschreibung wird gerade bearbeitet. */
			editingText: false,
			textEntwurf: '',
			/** Der Deckel ist aufgeklappt. */
			textOffen: false,
			/** Der Text reicht ueber den Deckel hinaus — erst dann lohnt „Mehr anzeigen". */
			textZuHoch: false,
			/** Die Zustaendigkeit wird gerade gewaehlt. */
			editingResponsible: false,
			/**
			 * Wer einen Arbeitsschritt bekommen darf — und damit auch, wer
			 * zustaendig sein darf.
			 *
			 * **Vom Server, nicht aus den Board-Mitgliedern.** Wen der Vorgang
			 * zulaesst, folgt aus der Sichtbarkeitsregel; im Browser nachgebaut
			 * waere das ihre zweite Fassung, und die zweite prueft niemand.
			 *
			 * `StepList` holt dieselbe Liste noch einmal fuer sich. Ein zweiter
			 * Aufruf auf einen billigen Endpunkt, dafuer bleibt der Vertrag der
			 * Schrittliste unangetastet.
			 */
			assignable: [] as string[],
		}
	},

	computed: {
		pending(): boolean {
			return (this.ticket?.id ?? 0) < 0
		},

		pendingEntry(): TicketEntry | undefined {
			return this.pending && this.ticket !== null ? this.outbox.ticketEntry(this.ticket.id) : undefined
		},

		/** Schritte und Anhänge ändern die Version des Vorgangs nicht; dieser Schlüssel lädt den Verlauf trotzdem neu. */
		historyKey(): string {
			const steps = this.steps.map((s) => `${s.id}:${s.done ? 1 : 0}:${s.assignedUserId ?? ''}`).join(',')
			const attachments = this.attachments.map((a) => a.id).join(',')
			return `${steps}|${attachments}`
		},

		paddedNumber(): string {
			return String(this.ticket?.number ?? 0).padStart(4, '0')
		},

		/**
		 * Ob die Überführungs-Aktion angeboten wird (#12): nur intern, nur wenn
		 * das Board sie eingeschaltet und ein Repo hinterlegt hat, und nur
		 * solange der Vorgang noch nicht überführt ist. Externe (Kunden als
		 * Gäste) sehen sie nie — die serverseitige Grenze steht zusätzlich im
		 * TicketService.
		 */
		nurLesen(): boolean {
			return this.viewer?.readOnly === true
		},

		canTransferToGithub(): boolean {
			return this.viewer?.role === 'internal'
				&& !this.nurLesen
				&& !this.pending
				&& this.githubEnabled
				&& this.githubRepo.trim() !== ''
				&& this.ticket !== null
				&& !this.ticket.githubIssueNumber
		},

		/** Die Fälligkeit als `Date` für den Datumswähler, oder null. */
		dueValue(): Date | null {
			return asDate(this.ticket?.dueDate ?? null)
		},

		/** Die Fälligkeit als Text für den Lesemodus (#345). */
		dueText(): string {
			const datum = this.dueValue
			return datum === null
				? t('projektwerk', 'Keine Frist')
				: datum.toLocaleDateString(undefined, { day: '2-digit', month: '2-digit', year: 'numeric' })
		},

		/** Ist die Fälligkeit gerissen? Ein fehlendes Datum nie (#72). */
		dueOverdue(): boolean {
			return this.ticket?.closedAt === null && isOverdue(this.ticket.dueDate ?? null)
		},

		/** Benennt den Dialog ueber die Ueberschrift, die ohnehin dasteht. */
		titleId(): string {
			return `pw-detail-title-${this.ticket?.id ?? 0}`
		},

		responsibleInputId(): string {
			return `pw-detail-responsible-${this.ticket?.id ?? 0}`
		},

		/**
		 * Speicherbar ist der Titel nur, wenn er nicht leer und gegenüber dem
		 * gespeicherten Stand geändert ist (#169). Anders als die Beschreibung
		 * ist er Pflicht — ein Vorgang ohne Namen darf nicht entstehen.
		 */
		titleSpeicherbar(): boolean {
			const entwurf = this.titleEntwurf.trim()
			return entwurf !== '' && entwurf !== (this.ticket?.title ?? '')
		},

		/** Leerer Entwurf und leere Beschreibung sind dasselbe — beides heisst `null`. */
		textGeaendert(): boolean {
			return this.textEntwurf.trim() !== (this.ticket?.description ?? '').trim()
		},

		/**
		 * Die Auswahlliste, wie `NcSelectUsers` sie erwartet.
		 *
		 * `subname` traegt die Firma.
		 *
		 * **Ohne `isGuest`.** Die Prop schaltet in `NcAvatar` auf einen anderen
		 * Bild-Endpunkt, und sie meint den **Kontotyp**. Unsere Rolle
		 * `external` sagt darueber nichts: „Was die Kundenseite zur Kundenseite
		 * macht, ist `role = 'external'` in `pwerk_members`, nicht ihr
		 * Kontotyp." Ein Vollkonto mit Rolle „Kundenseite" laedt sonst vom
		 * falschen Ort.
		 */
		assignableOptions(): PersonOption[] {
			return this.assignable.map((userId) => ({
				id: userId,
				displayName: this.nameOf(userId),
				user: userId,
				subname: this.companyOf(userId),
			}))
		},

		responsibleOption(): PersonOption | null {
			const userId = this.ticket?.responsibleUserId ?? null
			if (userId === null) {
				return null
			}

			return this.assignableOptions.find((o) => o.id === userId) ?? {
				id: userId,
				displayName: this.nameOf(userId),
				user: userId,
			}
		},

		columnTitle(): string {
			return this.columns.find((c) => c.id === this.ticket?.columnId)?.title ?? ''
		},

		/**
		 * Wie der Abschluss im Kopf steht (#171): das Ergebnis, wenn eines
		 * vermerkt ist, sonst das neutrale „Geschlossen" — so lesen sich auch die
		 * vor #171 geschlossenen Vorgänge ohne hinterlegtes Ergebnis richtig.
		 */
		closedLabel(): string {
			if (this.ticket?.closedOutcome === 'discarded') {
				return t('projektwerk', 'Verworfen')
			}
			if (this.ticket?.closedOutcome === 'done') {
				return t('projektwerk', 'Erledigt')
			}

			return t('projektwerk', 'Geschlossen')
		},

		/**
		 * Kennung auf Anzeigenamen, wie `WaitBadge` sie erwartet.
		 *
		 * **Der Server löst die Namen auf** (`resolvedName`) — im Browser
		 * nachzuschlagen bliebe ausgerechnet beim Gast stumm. Hier wird die
		 * Mitgliederliste nur in die Form gebracht, die die Marke liest.
		 */
		memberNames(): Record<string, string> {
			return Object.fromEntries(this.members.map((m) => [m.userId, m.resolvedName ?? m.userId]))
		},

	},

	watch: {
		/**
		 * Ein anderer Vorgang im selben Overlay.
		 *
		 * Angefangenes gehoert zum vorigen und darf nicht stehen bleiben — ein
		 * Entwurf im Textfeld landete sonst beim naechsten Speichern am falschen
		 * Vorgang.
		 */
		'ticket.id': {
			immediate: true,
			handler() {
				this.unterbereich = 'comments'
				this.editingTitle = false
				this.titleEntwurf = ''
				this.editingText = false
				this.editingResponsible = false
				this.textEntwurf = ''
				this.textOffen = false
				this.ladeAssignable()
			},
		},

		/** Der Deckel haengt an der Hoehe, und die kennt man erst nach dem Rendern. */
		'ticket.description': {
			immediate: true,
			handler() {
				this.$nextTick(() => this.messenDeckel())
			},
		},

		/** Beim Tippen mitwachsen (#160) — nach dem Rendern des neuen Werts. */
		textEntwurf() {
			if (this.editingText) {
				this.$nextTick(() => this.autoGrowText())
			}
		},
	},

	mounted() {
		this.messenDeckel()
	},

	methods: {
		t,

		/**
		 * Reicht der Text ueber den Deckel hinaus?
		 *
		 * Gemessen statt geschaetzt: Wie viele Zeilen ein Markdown-Abschnitt
		 * ergibt, haengt an Listen, Tabellen und der Fensterbreite. Ein
		 * Zeichenzaehler laege bei jedem zweiten Vorgang daneben — und „Mehr
		 * anzeigen" unter einem vollstaendig sichtbaren Text ist schlimmer als
		 * kein Knopf.
		 */
		messenDeckel(): void {
			const el = this.$refs.textbereich as HTMLElement | undefined
			this.textZuHoch = el !== undefined && el.scrollHeight > TEXT_DECKEL_PX + 1
		},

		async ladeAssignable(): Promise<void> {
			if (this.ticket === null) {
				return
			}
			try {
				this.assignable = this.pending
					? await fetchAssignableForNew(this.ticket.boardId, this.ticket.visibility)
					: await fetchAssignable(this.ticket.boardId, this.ticket.id)
			} catch {
				// Ohne Liste bleibt die Auswahl leer; alles Uebrige am Vorgang
				// funktioniert weiter. Eine Meldung waere hier Laerm.
				this.assignable = []
			}
		},

		/**
		 * Den Vorgang abschließen oder wieder öffnen (#168). Nur der Übergang
		 * offen↔geschlossen; das Backend setzt `closed_at` und zieht die
		 * Benachrichtigungen. Über `changed` läuft der frische Stand zurück, sodass
		 * Kopf (Knopf, „Geschlossen") und Karte gleich mitgehen.
		 */
		/**
		 * Abschließen mit Ergebnis (#171).
		 *
		 * @param outcome `'done'` (erledigt) oder `'discarded'` (verworfen).
		 */
		closeWith(outcome: 'done' | 'discarded'): Promise<void> {
			return this.setClosed(true, outcome)
		},

		reopen(): Promise<void> {
			return this.setClosed(false)
		},

		setArchived(archived: boolean): Promise<void> {
			return this.writeState({ archived }, t('projektwerk', 'Archivieren fehlgeschlagen'))
		},

		setClosed(schliessen: boolean, outcome?: 'done' | 'discarded'): Promise<void> {
			// Das Ergebnis begleitet nur das Abschließen; beim Wieder-öffnen löscht der Server es ohnehin.
			return this.writeState(
				schliessen ? { closed: true, outcome } : { closed: false },
				schliessen ? t('projektwerk', 'Abschließen fehlgeschlagen') : t('projektwerk', 'Wieder öffnen fehlgeschlagen'),
			)
		},

		async writeState(changes: TicketChanges, fehler: string): Promise<void> {
			if (this.ticket === null || this.busy) {
				return
			}

			this.busy = true
			try {
				const updated = await updateTicket(this.ticket.boardId, this.ticket.id, this.ticket.version, changes)
				this.$emit('changed', updated)
			} catch (e) {
				reportWriteError(e, fehler)
			} finally {
				this.busy = false
			}
		},

		/**
		 * Den Vorgang nach GitHub überführen (#12) — einseitig, einmalig. Bei
		 * Erfolg trägt der aktualisierte Vorgang Nummer und Adresse des Issues;
		 * die Aktion weicht dann dem Link. Fehler (kein Token, falsches Repo,
		 * GitHub nicht erreichbar) kommen als Servermeldung; der Vorgang bleibt
		 * unverändert.
		 */
		async transferToGithub(): Promise<void> {
			if (this.ticket === null || this.busy) {
				return
			}

			this.busy = true
			try {
				const updated = await transferTicketToGithub(this.ticket.boardId, this.ticket.id)
				this.$emit('changed', updated)
			} catch (e) {
				reportWriteError(e, t('projektwerk', 'Überführung nach GitHub fehlgeschlagen'))
			} finally {
				this.busy = false
			}
		},

		/**
		 * Den Direktlink über die Kennung kopieren, weil die angezeigte Nummer nur je Projekt eindeutig ist.
		 */
		async linkKopieren(): Promise<void> {
			if (this.ticket === null || this.pending) {
				return
			}

			const link = ticketLink(this.ticket.id)
			try {
				await navigator.clipboard.writeText(link)
				showSuccess(t('projektwerk', 'Link kopiert'))
			} catch {
				showError(t('projektwerk', 'Link konnte nicht kopiert werden: {link}', { link }))
			}
		},

		/**
		 * NcModal meldet X oder Esc (#367).
		 *
		 * @param sichtbar Der gewünschte Zustand; nur `false` heißt schließen.
		 */
		beiSchliessen(sichtbar: boolean): void {
			if (!sichtbar) {
				this.schliessen()
			}
		},

		/**
		 * Das Fenster schließen — nach dem Sichern aller Entwürfe (#367).
		 * Scheitert das Speichern, bleibt das Fenster offen.
		 */
		async schliessen(): Promise<void> {
			if (this.schliesst) {
				return
			}
			this.schliesst = true
			try {
				if (await this.entwuerfeSichern()) {
					this.$emit('close')
				}
			} finally {
				this.schliesst = false
			}
		},

		/**
		 * Offene Entwürfe speichern statt verwerfen (#367): Titel und
		 * Beschreibung des Vorgangs in **einem** Aufruf (zwei nacheinander
		 * scheiterten an der `version` des ersten), danach der offene
		 * Arbeitsschritt.
		 *
		 * @return `true`, wenn nichts offen war oder alles gespeichert ist.
		 */
		async entwuerfeSichern(): Promise<boolean> {
			if (this.ticket === null) {
				return true
			}

			const changes: { title?: string, description?: string | null } = {}
			if (this.editingTitle && this.titleSpeicherbar) {
				changes.title = this.titleEntwurf.trim()
			}
			if (this.editingText && this.textGeaendert) {
				const text = this.textEntwurf.trim()
				changes.description = text === '' ? null : text
			}

			if (Object.keys(changes).length > 0) {
				this.busy = true
				try {
					const updated = await this.writeFields(changes)
					this.$emit('changed', updated)
					this.cancelEditTitle()
					this.cancelEditText()
				} catch (e) {
					reportWriteError(e, t('projektwerk', 'Änderungen konnten nicht gespeichert werden'))

					return false
				} finally {
					this.busy = false
				}
			}

			const schritte = this.$refs.steps as { sichern?: () => Promise<boolean> } | undefined

			return schritte?.sichern ? await schritte.sichern() : true
		},

		startEditTitle(): void {
			if (this.nurLesen) {
				return
			}
			this.titleEntwurf = this.ticket?.title ?? ''
			this.editingTitle = true
		},

		cancelEditTitle(): void {
			this.editingTitle = false
			this.titleEntwurf = ''
		},

		/**
		 * Den Titel schreiben (#169). Pflichtfeld: ein leerer oder unveränderter
		 * Titel wird nicht gespeichert. Konflikterkennung über `version` wie bei
		 * den anderen Feldern.
		 */
		async saveTitle(): Promise<void> {
			if (this.ticket === null || this.busy || !this.titleSpeicherbar) {
				return
			}

			const titel = this.titleEntwurf.trim()
			this.busy = true
			try {
				const updated = await this.writeFields({ title: titel })
				this.$emit('changed', updated)
				this.editingTitle = false
				this.titleEntwurf = ''
			} catch (e) {
				reportWriteError(e, t('projektwerk', 'Titel konnte nicht gespeichert werden'))
			} finally {
				this.busy = false
			}
		},

		startEditText(): void {
			if (this.nurLesen) {
				return
			}
			this.textEntwurf = this.ticket?.description ?? ''
			this.editingText = true

			// **Cursor ans Ende, ans untere Ende gescrollt** (#200): Wer eine
			// Beschreibung erweitert, will unten weiterschreiben — nicht erst
			// oben landen und nach unten scrollen. Nach dem Rendern des Editors.
			this.$nextTick(() => {
				const feld = this.textareaEl()
				if (feld === null) {
					return
				}
				// Erst auf die Inhaltshöhe bringen (#160), dann Cursor und Blick
				// ans Ende — sonst maße die Höhe an einem noch leeren Feld.
				this.autoGrowText()
				feld.focus()
				const ende = feld.value.length
				feld.setSelectionRange(ende, ende)
				feld.scrollTop = feld.scrollHeight
			})
		},

		/** Das innere `textarea` des Beschreibungs-Editors, sofern gerendert. */
		textareaEl(): HTMLTextAreaElement | null {
			const wrapper = this.$refs.texteditor as { $el?: HTMLElement } | undefined
			const feld = wrapper?.$el?.querySelector('textarea')

			return feld instanceof HTMLTextAreaElement ? feld : null
		},

		/**
		 * Das Eingabefeld auf die Höhe seines Inhalts bringen (#160).
		 *
		 * Erst `auto`, damit `scrollHeight` die **tatsächliche** Inhaltshöhe misst
		 * und nicht die zuletzt gesetzte; dann diese Höhe fest. Die Ober- und
		 * Untergrenze stehen in der CSS — jenseits der Obergrenze deckelt
		 * `max-height` und das Feld scrollt selbst.
		 */
		autoGrowText(): void {
			const feld = this.textareaEl()
			if (feld === null) {
				return
			}
			feld.style.height = 'auto'
			feld.style.height = feld.scrollHeight + 'px'
		},

		/**
		 * Markdown an der Cursorstelle einfügen (#161).
		 *
		 * Kein zweiter Editor: Die Knöpfe schreiben genau die Syntax, die man
		 * sonst selbst tippt, in denselben Text. `bold` klammert die Auswahl
		 * (oder setzt ein leeres Paar und stellt den Cursor hinein);
		 * `bullet`/`ordered` stellen jeder berührten Zeile ihr Zeichen voran.
		 *
		 * @param art Welche Formatierung eingefügt wird.
		 */
		applyFormat(art: 'bold' | 'bullet' | 'ordered'): void {
			const feld = this.textareaEl()
			if (feld === null) {
				return
			}
			const wert = this.textEntwurf
			const start = feld.selectionStart
			const ende = feld.selectionEnd

			if (art === 'bold') {
				const auswahl = wert.slice(start, ende)
				if (auswahl === '') {
					this.replaceRange(feld, start, ende, '****', start + 2, start + 2)
				} else {
					this.replaceRange(feld, start, ende, `**${auswahl}**`, start + 2, ende + 2)
				}

				return
			}

			// Zeilenweise: die Auswahl auf ganze Zeilen ausdehnen, dann jeder
			// berührten Zeile ihr Präfix voranstellen.
			const zeilenAnfang = wert.lastIndexOf('\n', start - 1) + 1
			const block = wert.slice(zeilenAnfang, ende)
			let nummer = 0
			const ersetzt = block.split('\n').map((zeile) => {
				nummer++

				return (art === 'bullet' ? '- ' : `${nummer}. `) + zeile
			}).join('\n')

			this.replaceRange(feld, zeilenAnfang, ende, ersetzt, zeilenAnfang, zeilenAnfang + ersetzt.length)
		},

		/**
		 * Einen Bereich des Entwurfs ersetzen und danach Auswahl, Fokus und Höhe
		 * nachführen — der gemeinsame Weg aller Toolbar-Knöpfe.
		 *
		 * @param feld Das Eingabefeld.
		 * @param von Beginn des zu ersetzenden Bereichs.
		 * @param bis Ende des zu ersetzenden Bereichs.
		 * @param text Der einzusetzende Text.
		 * @param auswahlVon Wohin die Auswahl danach beginnt.
		 * @param auswahlBis Wohin die Auswahl danach endet.
		 */
		replaceRange(feld: HTMLTextAreaElement, von: number, bis: number, text: string, auswahlVon: number, auswahlBis: number): void {
			const wert = this.textEntwurf
			this.textEntwurf = wert.slice(0, von) + text + wert.slice(bis)

			this.$nextTick(() => {
				feld.focus()
				feld.setSelectionRange(auswahlVon, auswahlBis)
				this.autoGrowText()
			})
		},

		cancelEditText(): void {
			this.editingText = false
			this.textEntwurf = ''
		},

		/**
		 * Die Beschreibung schreiben.
		 *
		 * Leer heisst ausdruecklich `null` und nicht `''` — sonst stuende in der
		 * Datenbank eine leere Zeichenkette, und der Leerzustand im Vorgang
		 * unterschiede sich nicht mehr von „nie etwas eingetragen".
		 */
		async saveText(): Promise<void> {
			if (this.ticket === null || this.busy || !this.textGeaendert) {
				return
			}

			const text = this.textEntwurf.trim()
			this.busy = true
			try {
				const updated = await this.writeFields({ description: text === '' ? null : text })
				this.$emit('changed', updated)
				this.editingText = false
				this.textEntwurf = ''
			} catch (e) {
				reportWriteError(e, t('projektwerk', 'Beschreibung konnte nicht gespeichert werden'))
			} finally {
				this.busy = false
			}
		},

		startEditResponsible(): void {
			this.editingResponsible = true
		},

		/**
		 * Die Zustaendigkeit setzen oder loeschen.
		 *
		 * Der leere Wert sendet ausdruecklich `null` — weggelassen hiesse
		 * „unveraendert", und die Zustaendigkeit liesse sich nie wieder entfernen.
		 *
		 * @param option Die gewaehlte Person, oder null beim Leeren.
		 */
		async setResponsible(option: PersonOption | PersonOption[] | null): Promise<void> {
			if (this.ticket === null || this.busy) {
				return
			}

			const gewaehlt = Array.isArray(option) ? (option[0] ?? null) : option
			const userId = gewaehlt?.id ?? null
			if (userId === (this.ticket.responsibleUserId ?? null)) {
				return
			}

			this.busy = true
			try {
				const updated = await this.writeFields({ responsibleUserId: userId })
				this.$emit('changed', updated)
			} catch (e) {
				reportWriteError(e, t('projektwerk', 'Zuständigkeit konnte nicht gesetzt werden'))
			} finally {
				this.busy = false
			}
		},

		/**
		 * Die Fälligkeit des Vorgangs setzen oder löschen (#72).
		 *
		 * Der Leerstring löscht: `null` filtert der Controller als „nicht
		 * geschickt" heraus, also trägt der Leerstring das Abnehmen einer Frist.
		 *
		 * @param value Das gewählte Datum, oder null zum Löschen.
		 */
		async setDue(value: Date | null): Promise<void> {
			if (this.ticket === null || this.busy) {
				return
			}

			const iso = toIsoDay(value)
			if ((iso ?? null) === (this.ticket.dueDate ?? null)) {
				return
			}

			this.busy = true
			try {
				const updated = await this.writeFields({ dueDate: iso ?? '' })
				this.$emit('changed', updated)
			} catch (e) {
				reportWriteError(e, t('projektwerk', 'Fälligkeit konnte nicht gesetzt werden'))
			} finally {
				this.busy = false
			}
		},

		/**
		 * Titel, Beschreibung, Zuständigkeit, Frist schreiben; ein noch nicht gespeicherter Vorgang nimmt sie in sein Anlegen auf.
		 *
		 * @param changes Die neuen Werte; `dueDate: ''` löscht die Frist.
		 * @param changes.title
		 * @param changes.description
		 * @param changes.responsibleUserId
		 * @param changes.dueDate
		 */
		async writeFields(changes: { title?: string, description?: string | null, responsibleUserId?: string | null, dueDate?: string }): Promise<Ticket> {
			const ticket = this.ticket as Ticket
			if (this.pending) {
				const lokal = { ...changes, dueDate: changes.dueDate === undefined ? undefined : (changes.dueDate === '' ? null : changes.dueDate) }
				const ohneLuecken = Object.fromEntries(Object.entries(lokal).filter(([, v]) => v !== undefined))
				if (!(await this.outbox.updatePendingTicket(ticket.id, ohneLuecken))) {
					throw { status: 0, message: t('projektwerk', 'Der Vorgang wird gerade gesendet. Änderungen sind gleich danach möglich.'), notJson: false }
				}

				return { ...ticket, ...ohneLuecken } as Ticket
			}

			try {
				return await updateTicket(ticket.boardId, ticket.id, ticket.version, changes)
			} catch (e) {
				if (!isApiError(e) || !isTransient(e)) {
					throw e
				}
				// Die Änderung kann trotz fehlender Antwort angekommen sein; ein blinder zweiter Versuch endete im Versionskonflikt.
				const aktuell = (await fetchTicket(ticket.boardId, ticket.id)).ticket
				const ziel: Record<string, unknown> = { ...changes, dueDate: changes.dueDate === '' ? null : changes.dueDate }
				const angekommen = Object.entries(ziel).every(([feld, wert]) => wert === undefined || (aktuell as unknown as Record<string, unknown>)[feld] === wert)

				// Hat inzwischen jemand anderes geändert, soll der Konflikt sichtbar werden statt überschrieben.
				return angekommen ? aktuell : await updateTicket(ticket.boardId, ticket.id, ticket.version, changes)
			}
		},

		/** Einen nicht gespeicherten Vorgang samt seiner Schritte und Kommentare verwerfen. */
		verwerfen(): void {
			if (this.pendingEntry !== undefined) {
				this.outbox.discard(this.pendingEntry.id)
			}
			this.$emit('close')
		},

		/**
		 * Der vom Server aufgelöste Name, sonst die Kennung.
		 *
		 * Nie nur die Kennung, wo ein Name da ist: Bei einem Gastkonto stünde
		 * dort sonst ein 64-stelliger Hash.
		 *
		 * @param userId Kennung der Person.
		 */
		nameOf(userId: string | null): string {
			if (userId === null) {
				return ''
			}
			return this.members.find((m) => m.userId === userId)?.resolvedName ?? userId
		},

		/**
		 * @param userId Kennung der Person.
		 */
		roleOf(userId: string | null): string {
			return this.members.find((m) => m.userId === userId)?.role ?? 'internal'
		},

		/**
		 * Die Firma dieser Person (#309), mit Rückfall auf die aus der Rolle
		 * abgeleitete Board-Firma.
		 *
		 * @param userId Kennung der Person.
		 */
		companyOf(userId: string | null): string {
			const member = this.members.find((m) => m.userId === userId)
			return member?.company ?? (this.roleOf(userId) === 'external' ? this.customer : this.orgInternal)
		},

		/**
		 * Firmenzeile mit Tätigkeit: die Firma **der Person** (#309), nicht mehr
		 * aus der Rolle abgeleitet. Der Ersteller ist evtl. kein aktuelles
		 * Mitglied mehr — dann trägt `role` (am Ticket gespeichert) den Rückfall.
		 *
		 * @param userId Kennung der Person.
		 * @param role Rolle als Rückfall, falls keine Firma gepflegt ist.
		 * @param suffix Was diese Person hier getan hat.
		 */
		orgLine(userId: string | null, role: string, suffix: string): string {
			const member = this.members.find((m) => m.userId === userId)
			const org = member?.company ?? (role === 'internal' ? this.orgInternal : this.customer)
			return !org ? suffix : org + ' · ' + suffix
		},
	},
})
</script>
