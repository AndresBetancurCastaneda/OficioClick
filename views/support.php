<!-- El controlador permite solicitudes sin sesión únicamente para cambios de contraseña. -->
<section class="section">
    <div class="container support-layout">
        <div class="panel-card support-intro">
            <span class="eyebrow">Servicio al cliente</span>
            <h1>Soporte y quejas</h1>
            <p>Comunícanos incumplimientos de reservas, problemas de pago, inconvenientes con un trabajador o cliente, o cualquier otra situación relacionada con OficioClick.</p>
            <div class="support-contact">
                <p><strong>Correo:</strong> <a href="mailto:ac20061234@gmail.com">ac20061234@gmail.com</a></p>
                <p><strong>WhatsApp o llamada:</strong> <a href="tel:+573135409526">313 540 9526</a></p>
            </div>
            <p class="muted-text">Clientes y trabajadores pueden enviar solicitudes con sesión iniciada. Si olvidaste tu contraseña, también puedes pedir el cambio sin iniciar sesión; el equipo administrador te contactará por correo o teléfono en un máximo de 3 horas. El contenido es privado y solo lo consulta el equipo administrador.</p>
            <p class="muted-text"><strong>Nota:</strong> No incluyas tu contraseña actual en el mensaje.</p>
        </div>

        <div class="panel-card">
            <h2 id="support-request">Enviar una solicitud</h2>
            <form method="post" action="index.php" class="form-grid"<?php echo $formErrorDescription; ?>>
                <input type="hidden" name="action" value="submit-support">
                <?php echo csrfField(); ?>
                <label>
                    Tipo de solicitud
                    <select name="support_type" required>
                        <option value="">Selecciona una opción</option>
                        <?php if (isLoggedIn()): ?>
                            <option value="Queja cliente">Queja de un cliente</option>
                            <option value="Queja trabajador">Queja de un trabajador</option>
                            <option value="Incumplimiento de reserva">Incumplimiento de reserva</option>
                            <option value="Pago">Problema de pago</option>
                        <?php endif; ?>
                        <option value="Cambio de contraseña">Cambio de contraseña</option>
                        <?php if (isLoggedIn()): ?>
                            <option value="Otro">Otro inconveniente</option>
                        <?php endif; ?>
                    </select>
                </label>
                <label>
                    Nombre
                    <input type="text" name="support_name" maxlength="120" value="<?php echo e(isLoggedIn() ? $_SESSION['user']['name'] : ''); ?>" required>
                </label>
                <label>
                    Correo
                    <input type="email" name="support_email" maxlength="150" value="<?php echo e(isLoggedIn() ? $_SESSION['user']['email'] : ''); ?>" required>
                </label>
                <label>
                    Teléfono
                    <input type="tel" name="support_phone" maxlength="40" value="">
                </label>
                <label class="full-width">
                    Asunto
                    <input type="text" name="support_subject" maxlength="150" required>
                </label>
                <label class="full-width">
                    Describe lo ocurrido
                    <textarea name="support_message" minlength="10" maxlength="4000" rows="7" required></textarea>
                </label>
                <div class="form-actions full-width">
                    <button class="btn btn-primary" type="submit">Enviar solicitud</button>
                </div>
            </form>
        </div>
    </div>
</section>
