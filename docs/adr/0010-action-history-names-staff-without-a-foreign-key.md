# The Action history names the staff member without a foreign key

Staff are users of the host application, whose model and table Lodgekit does not own, so `reservation_actions` stores them as a nullable morph with no foreign key. It is null for an action performed outside the panel. The host may delete the user later: the entry stays and the history shows a "deleted user" marker.
