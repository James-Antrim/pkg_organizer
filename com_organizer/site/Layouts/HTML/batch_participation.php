<?php
/**
 * @package     Organizer
 * @extension   com_organizer
 * @author      James Antrim, <james.antrim@nm.thm.de>
 * @author      Florian Fenzl, <florian.fenzl@mni.thm.de>
 * @copyright   2020 TH Mittelhessen
 * @license     GNU GPL v.3
 * @link        www.thm.de
 */

use THM\Organizer\Adapters\{HTML, Text};

?>
<div class="modal hide fade" id="modal-participation">
    <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal">&#215;</button>
        <h3><?php echo Text::_('ORGANIZER_UPDATE_PARTICIPATION'); ?>
    </div>
    <div class="modal-body modal-batch form-horizontal">
        <?php foreach ($this->filterForm->getGroup('batch') as $batchField) : ?>
            <div class='control-group'>
                <div class='control-label'>
                    <?php echo $batchField->label; ?>
                </div>
                <div class='controls'>
                    <?php echo $batchField->input; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="modal-footer">
        <button class="btn btn-primary" type="submit" onclick="Joomla.submitbutton('bookings.batch');">
            <?php echo HTML::icon('fa fa-sync'); ?>
            <?php echo Text::_('ORGANIZER_UPDATE'); ?>
        </button>
        <button class="btn" type="button" data-dismiss="modal">
            <?php echo HTML::icon('fa fa-times'); ?>
            <?php echo Text::_('ORGANIZER_CANCEL'); ?>
        </button>
    </div>
</div>
